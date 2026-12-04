<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar;

use LogicException;
use Monolog\Handler\PsrHandler;
use Monolog\Logger;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Extension\ProfilerExtension;
use Twig\Profiler\Profile;
use ZiraPHP\DebugBar\Collector\LogCollector;
use ZiraPHP\DebugBar\Collector\QueryCollector;
use ZiraPHP\DebugBar\Collector\RequestCollector;
use ZiraPHP\DebugBar\Collector\TemplateCollector;
use ZiraPHP\DebugBar\Collector\TimeCollector;
use ZiraPHP\DebugBar\Exception\ConfigurationException;
use ZiraPHP\Interfaces\ApplicationInterface;
use ZiraPHP\Interfaces\Container\ContainerInterface;
use ZiraPHP\Interfaces\Container\ServiceProviderInterface;
use ZiraPHP\Interfaces\Routing\RouterInterface;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;

/**
 * Adds the debug bar to a ZiraPHP application in debug mode.
 *
 * Configuration comes from the constructor, or from the "debugbar" key of
 * ziraphp/service-provider's configuration (config/debugbar.php):
 *
 *     [
 *         'enabled' => null,      // defaults to the application's debug mode
 *         'except' => ['/api/*'], // paths that never get the toolbar
 *     ]
 *
 * When enabled it pipes DebugBarMiddleware and connects the collectors to
 * ziraphp/logging (or any Monolog logger), ziraphp/orm and Twig, when they
 * are installed. When disabled it does nothing.
 */
final class DebugBarServiceProvider implements ServiceProviderInterface
{
    private const LOG_MANAGER = 'ZiraPHP\\Logging\\LogManager';

    private const CONNECTION_MANAGER = 'ZiraPHP\\Orm\\ConnectionManager';

    /** @param array<string, mixed>|null $config Overrides the "debugbar" configuration. */
    public function __construct(private readonly ?array $config = null)
    {
    }

    public function register(ContainerInterface $container): void
    {
        $container->singleton(TimeCollector::class);
        $container->singleton(LogCollector::class);
        $container->singleton(QueryCollector::class);
        $container->singleton(RequestCollector::class, static function (ContainerInterface $c): RequestCollector {
            $router = $c->bound(RouterInterface::class) ? $c->get(RouterInterface::class) : null;

            return new RequestCollector($router instanceof RouterInterface ? $router : null);
        });
        if (class_exists(Profile::class)) {
            $container->singleton(TemplateCollector::class);
        }
        $container->singleton(DebugBar::class, static function (ContainerInterface $c): DebugBar {
            $collectors = [
                self::typed($c, RequestCollector::class),
                self::typed($c, TimeCollector::class),
                self::typed($c, LogCollector::class),
                self::typed($c, QueryCollector::class),
            ];
            if (class_exists(Profile::class)) {
                $collectors[] = self::typed($c, TemplateCollector::class);
            }

            return new DebugBar($collectors);
        });
        $container->singleton(DebugBarMiddleware::class, function (ContainerInterface $c): DebugBarMiddleware {
            return new DebugBarMiddleware(
                self::typed($c, DebugBar::class),
                self::typed($c, StreamFactoryInterface::class),
                $this->except($c),
            );
        });
    }

    public function boot(ApplicationInterface $application): void
    {
        $container = $application->getContainer();
        if (!$this->enabled($container)) {
            return;
        }

        $application->pipe(DebugBarMiddleware::class);
        $this->connectLogs($container);
        $this->connectQueries($container);
        $this->connectTemplates($container);
    }

    /** Send log records to the Logs tab, through every ziraphp/logging channel or a Monolog logger. */
    private function connectLogs(ContainerInterface $container): void
    {
        if (!class_exists(PsrHandler::class)) {
            return;
        }
        $loggers = [];
        if ($container->bound(self::LOG_MANAGER)) {
            $manager = $container->get(self::LOG_MANAGER);
            $names = [$manager, 'getChannelNames'];
            $channel = [$manager, 'channel'];
            if (is_callable($names) && is_callable($channel)) {
                foreach ((array) $names() as $name) {
                    $loggers[] = $channel($name);
                }
            }
        } elseif ($container->bound(LoggerInterface::class)) {
            $loggers[] = $container->get(LoggerInterface::class);
        }

        $handler = new PsrHandler(self::typed($container, LogCollector::class));
        foreach ($loggers as $logger) {
            if ($logger instanceof Logger) {
                $logger->pushHandler($handler);
            }
        }
    }

    /** Send every query from ziraphp/orm's connections to the Queries tab. */
    private function connectQueries(ContainerInterface $container): void
    {
        if (!$container->bound(self::CONNECTION_MANAGER)) {
            return;
        }
        $manager = $container->get(self::CONNECTION_MANAGER);
        $names = [$manager, 'names'];
        $connection = [$manager, 'connection'];
        if (!is_callable($names) || !is_callable($connection)) {
            return;
        }

        $listener = self::typed($container, QueryCollector::class)->listener();
        foreach ((array) $names() as $name) {
            $listen = [$connection($name), 'listen'];
            if (is_callable($listen)) {
                $listen($listener);
            }
        }
    }

    /** Profile Twig templates for the Templates tab. */
    private function connectTemplates(ContainerInterface $container): void
    {
        if (!class_exists(ProfilerExtension::class) || !$container->bound(Environment::class)) {
            return;
        }
        $twig = $container->get(Environment::class);
        if (!$twig instanceof Environment || $twig->hasExtension(ProfilerExtension::class)) {
            return;
        }
        try {
            $twig->addExtension(new ProfilerExtension(self::typed($container, TemplateCollector::class)->getProfile()));
        } catch (LogicException) {
            // Twig is already initialised (a template was rendered during boot); skip profiling.
        }
    }

    private function enabled(ContainerInterface $container): bool
    {
        $enabled = $this->config($container)['enabled'] ?? null;
        if ($enabled !== null) {
            if (!is_bool($enabled)) {
                throw new ConfigurationException('"enabled" must be true, false or null.');
            }

            return $enabled;
        }
        if (!$container->bound(ApplicationInterface::class)) {
            return false;
        }
        $isDebug = [$container->get(ApplicationInterface::class), 'isDebug'];

        return is_callable($isDebug) && $isDebug() === true;
    }

    /** @return list<string> */
    private function except(ContainerInterface $container): array
    {
        $except = $this->config($container)['except'] ?? [];
        if (!is_array($except)) {
            throw new ConfigurationException('"except" must be a list of paths.');
        }
        $paths = [];
        foreach ($except as $path) {
            if (!is_string($path) || $path === '') {
                throw new ConfigurationException('"except" must be a list of paths.');
            }
            $paths[] = $path;
        }

        return $paths;
    }

    /** @return array<string, mixed> */
    private function config(ContainerInterface $container): array
    {
        if ($this->config !== null) {
            return $this->config;
        }
        if (!$container->bound(ConfigInterface::class)) {
            return [];
        }
        $config = $container->get(ConfigInterface::class);
        if (!$config instanceof ConfigInterface) {
            return [];
        }
        $debugbar = $config->get('debugbar', []);
        if (!is_array($debugbar)) {
            throw new ConfigurationException('The "debugbar" configuration must be an array.');
        }

        /** @var array<string, mixed> $debugbar */
        return $debugbar;
    }

    /**
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    private static function typed(ContainerInterface $container, string $id): object
    {
        $service = $container->get($id);
        if (!$service instanceof $id) {
            throw new ConfigurationException(sprintf('Container entry "%s" is not a %s.', $id, $id));
        }

        return $service;
    }
}

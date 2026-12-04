<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests;

use Monolog\Logger;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Twig\Environment;
use Twig\Extension\ProfilerExtension;
use Twig\Loader\ArrayLoader;
use ZiraPHP\Core\Application;
use ZiraPHP\DebugBar\Collector\LogCollector;
use ZiraPHP\DebugBar\Collector\QueryCollector;
use ZiraPHP\DebugBar\Collector\RequestCollector;
use ZiraPHP\DebugBar\Collector\TemplateCollector;
use ZiraPHP\DebugBar\Collector\TimeCollector;
use ZiraPHP\DebugBar\DebugBar;
use ZiraPHP\DebugBar\DebugBarMiddleware;
use ZiraPHP\DebugBar\DebugBarServiceProvider;
use ZiraPHP\DebugBar\Exception\ConfigurationException;
use ZiraPHP\DebugBar\Tests\Fixtures\FakeConnectionManager;
use ZiraPHP\DebugBar\Tests\Fixtures\FakeLogManager;
use ZiraPHP\ServiceProvider\Config\ConfigInterface;
use ZiraPHP\ServiceProvider\Config\Repository;

final class DebugBarServiceProviderTest extends TestCase
{
    private function app(bool $debug = true): Application
    {
        $application = new Application(dirname(__DIR__), null, $debug);
        $application->getRouter()->get('/', static fn (): string => '<html><body><h1>Home</h1></body></html>');
        $application->getRouter()->get('/api', static fn (): array => ['ok' => true]);

        return $application;
    }

    public function testAddsTheToolbarInDebugMode(): void
    {
        $application = $this->app();
        $application->register(new DebugBarServiceProvider());

        $response = $application->handle(new ServerRequest('GET', '/'));
        $body = (string) $response->getBody();

        self::assertStringContainsString('<h1>Home</h1><div id="zira-debugbar"', $body);
        self::assertStringContainsString('data-collector="request"', $body);
        self::assertStringContainsString('data-collector="templates"', $body);
        self::assertStringStartsWith('total;dur=', $response->getHeaderLine('Server-Timing'));

        $api = $application->handle(new ServerRequest('GET', '/api'));
        self::assertStringNotContainsString('zira-debugbar', (string) $api->getBody());

        $container = $application->getContainer();
        $debugBar = $container->get(DebugBar::class);
        self::assertInstanceOf(DebugBar::class, $debugBar);
        self::assertSame(
            ['request', 'time', 'logs', 'queries', 'templates'],
            array_keys($debugBar->getCollectors()),
        );
        self::assertSame($container->get(LogCollector::class), $debugBar->getCollector('logs'));
        self::assertInstanceOf(RequestCollector::class, $container->get(RequestCollector::class));
        self::assertInstanceOf(TimeCollector::class, $container->get(TimeCollector::class));
        self::assertInstanceOf(DebugBarMiddleware::class, $container->get(DebugBarMiddleware::class));
    }

    public function testDoesNothingOutsideDebugMode(): void
    {
        $application = $this->app(false);
        $manager = new FakeConnectionManager();
        $application->getContainer()->set('ZiraPHP\\Orm\\ConnectionManager', $manager);
        $application->register(new DebugBarServiceProvider());

        $response = $application->handle(new ServerRequest('GET', '/'));

        self::assertStringNotContainsString('zira-debugbar', (string) $response->getBody());
        self::assertFalse($response->hasHeader('Server-Timing'));
        self::assertSame([], $manager->connections['main']->listeners);
    }

    public function testEnabledOverridesDebugMode(): void
    {
        $application = $this->app(false);
        $application->getContainer()->set(ConfigInterface::class, new Repository([
            'debugbar' => ['enabled' => true, 'except' => ['/']],
        ]));
        $application->register(new DebugBarServiceProvider());

        $response = $application->handle(new ServerRequest('GET', '/'));

        self::assertTrue($response->hasHeader('Server-Timing'));
        self::assertStringNotContainsString('zira-debugbar', (string) $response->getBody());

        $off = $this->app();
        $off->register(new DebugBarServiceProvider(['enabled' => false]));
        self::assertFalse($off->handle(new ServerRequest('GET', '/'))->hasHeader('Server-Timing'));
    }

    public function testConnectsOrmConnections(): void
    {
        $application = $this->app();
        $manager = new FakeConnectionManager();
        $application->getContainer()->set('ZiraPHP\\Orm\\ConnectionManager', $manager);
        $application->register(new DebugBarServiceProvider());
        $application->boot();

        $manager->connections['main']->run('select * from users', [1], 2.5);
        $manager->connections['reporting']->run('select count(*) from orders', [], 1.0);

        $queries = $application->getContainer()->get(QueryCollector::class);
        self::assertInstanceOf(QueryCollector::class, $queries);
        self::assertSame(2, $queries->count());
        self::assertStringContainsString('reporting', $queries->renderPanel());
    }

    public function testConnectsLogManagerChannels(): void
    {
        $application = $this->app();
        $manager = new FakeLogManager();
        $application->getContainer()->set('ZiraPHP\\Logging\\LogManager', $manager);
        $application->getContainer()->set(LoggerInterface::class, new Logger('ignored'));
        $application->register(new DebugBarServiceProvider());
        $application->boot();

        $manager->channel('app')->info('Hello {name}', ['name' => 'Ada']);
        $manager->channel('audit')->warning('Changed');

        $logs = $application->getContainer()->get(LogCollector::class);
        self::assertInstanceOf(LogCollector::class, $logs);
        self::assertSame(['Hello Ada', 'Changed'], array_column($logs->getRecords(), 'message'));
        self::assertTrue($logs->hasWarning());
    }

    public function testConnectsAMonologLogger(): void
    {
        $application = $this->app();
        $logger = new Logger('app');
        $application->getContainer()->set(LoggerInterface::class, $logger);
        $application->register(new DebugBarServiceProvider());
        $application->boot();

        $logger->error('Broken');

        $logs = $application->getContainer()->get(LogCollector::class);
        self::assertInstanceOf(LogCollector::class, $logs);
        self::assertSame('error', $logs->getRecords()[0]['level']);
        self::assertSame('Broken', $logs->getRecords()[0]['message']);
    }

    public function testProfilesTwig(): void
    {
        $application = $this->app();
        $twig = new Environment(new ArrayLoader(['home.twig' => 'home']));
        $application->getContainer()->set(Environment::class, $twig);
        $application->register(new DebugBarServiceProvider());
        $application->boot();

        self::assertTrue($twig->hasExtension(ProfilerExtension::class));
        $twig->render('home.twig');
        $templates = $application->getContainer()->get(TemplateCollector::class);
        self::assertInstanceOf(TemplateCollector::class, $templates);
        $templates->collect(new ServerRequest('GET', '/'), new \Nyholm\Psr7\Response());
        self::assertSame('home.twig', $templates->getTemplates()[0]['name']);
    }

    public function testSkipsTwigThatIsAlreadyInitialised(): void
    {
        $application = $this->app();
        $twig = new Environment(new ArrayLoader(['home.twig' => 'home']));
        $twig->render('home.twig');
        $application->getContainer()->set(Environment::class, $twig);
        $application->register(new DebugBarServiceProvider());
        $application->boot();

        self::assertFalse($twig->hasExtension(ProfilerExtension::class));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function invalidConfigurations(): iterable
    {
        yield 'enabled' => [['enabled' => 'yes']];
        yield 'except' => [['except' => '/api']];
        yield 'except path' => [['except' => ['']]];
    }

    /** @param array<string, mixed> $config */
    #[DataProvider('invalidConfigurations')]
    public function testRejectsInvalidConfiguration(array $config): void
    {
        $application = $this->app();
        $application->register(new DebugBarServiceProvider($config));

        $this->expectException(ConfigurationException::class);

        $application->boot();
        $application->getContainer()->get(DebugBarMiddleware::class);
    }

    public function testRejectsANonArrayConfiguration(): void
    {
        $application = $this->app();
        $application->getContainer()->set(ConfigInterface::class, new Repository(['debugbar' => 'on']));
        $application->register(new DebugBarServiceProvider());

        $this->expectException(ConfigurationException::class);

        $application->boot();
    }

    public function testIsDiscoverable(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../composer.json'), true);

        self::assertIsArray($composer);
        $extra = $composer['extra'] ?? null;
        self::assertIsArray($extra);
        $ziraphp = $extra['ziraphp'] ?? null;
        self::assertIsArray($ziraphp);
        self::assertSame([DebugBarServiceProvider::class], $ziraphp['providers'] ?? null);
    }
}

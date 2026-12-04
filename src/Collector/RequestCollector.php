<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;
use ZiraPHP\DebugBar\Html;
use ZiraPHP\Interfaces\Routing\RouterInterface;

/** The request, the matched route and the response. Secrets are masked; bodies are not shown. */
final class RequestCollector implements CollectorInterface
{
    /** @var array<string, string> */
    private array $summary = [];

    /** @var array<string, string> */
    private array $route = [];

    /** @var array<string, string> */
    private array $query = [];

    /** @var array<string, string> */
    private array $requestHeaders = [];

    /** @var array<string, string> */
    private array $responseHeaders = [];

    private int $status = 0;

    public function __construct(private readonly ?RouterInterface $router = null)
    {
    }

    public function getName(): string
    {
        return 'request';
    }

    public function getTitle(): string
    {
        return 'Request';
    }

    public function reset(): void
    {
        $this->summary = [];
        $this->route = [];
        $this->query = [];
        $this->requestHeaders = [];
        $this->responseHeaders = [];
        $this->status = 0;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
        $this->status = $response->getStatusCode();
        $this->summary = [
            'Method' => $request->getMethod(),
            'URL' => (string) $request->getUri()->withUserInfo('')->withQuery(''),
            'Status' => trim($this->status . ' ' . $response->getReasonPhrase()),
        ];
        $this->route = $this->route($request);
        foreach ($request->getQueryParams() as $name => $value) {
            $this->query[(string) $name] = Html::sensitive((string) $name) ? Html::MASK : Html::export($value);
        }
        $this->requestHeaders = self::headers($request->getHeaders());
        foreach (array_keys($request->getCookieParams()) as $name) {
            $this->requestHeaders['Cookie: ' . $name] = Html::MASK;
        }
        $this->responseHeaders = self::headers($response->getHeaders());
    }

    public function getBadge(): string
    {
        return $this->status === 0 ? '' : (string) $this->status;
    }

    public function hasWarning(): bool
    {
        return $this->status >= 400;
    }

    public function renderPanel(): string
    {
        return Html::table($this->summary)
            . '<h4>Route</h4>' . Html::table($this->route, 'No route matched.')
            . '<h4>Query</h4>' . Html::table($this->query)
            . '<h4>Request headers</h4>' . Html::table($this->requestHeaders)
            . '<h4>Response headers</h4>' . Html::table($this->responseHeaders);
    }

    /** @return array<string, string> */
    private function route(ServerRequestInterface $request): array
    {
        if ($this->router === null) {
            return [];
        }
        try {
            $match = $this->router->match($request);
        } catch (Throwable) {
            return [];
        }

        $route = $match->getRoute();
        $handler = $route->getHandler();
        $rows = [
            'Name' => $route->getName() ?? '(unnamed)',
            'Path' => $route->getPath(),
            'Handler' => is_array($handler)
                ? implode('::', array_map(static fn (mixed $part): string => Html::export($part), $handler))
                : Html::export($handler),
        ];
        foreach ($match->getParameters() as $name => $value) {
            $rows['Parameter: ' . $name] = Html::export($value);
        }

        return $rows;
    }

    /**
     * @param array<array-key, array<array-key, string>> $headers
     * @return array<string, string>
     */
    private static function headers(array $headers): array
    {
        $rows = [];
        foreach ($headers as $name => $values) {
            $name = (string) $name;
            $rows[$name] = Html::sensitive($name) ? Html::MASK : implode(', ', $values);
        }

        return $rows;
    }
}

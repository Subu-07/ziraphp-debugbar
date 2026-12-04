<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Collects data for every request, adds a Server-Timing header, and inserts
 * the toolbar before </body> in full HTML pages. AJAX and HTMX requests,
 * downloads and paths in $except get the header but no toolbar.
 *
 * Only use it in development: the toolbar shows internal details.
 */
final class DebugBarMiddleware implements MiddlewareInterface
{
    /** @param list<string> $except Paths without the toolbar; "*" matches anything, e.g. "/admin/reports/*". */
    public function __construct(
        private readonly DebugBar $debugBar,
        private readonly StreamFactoryInterface $streams,
        private readonly array $except = [],
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $this->debugBar->reset();
        $response = $handler->handle($request);
        $this->debugBar->collect($request, $response);

        $timing = $this->debugBar->getServerTiming();
        if ($timing !== '') {
            $response = $response->withAddedHeader('Server-Timing', $timing);
        }

        return $this->shouldInject($request, $response) ? $this->inject($response) : $response;
    }

    private function shouldInject(ServerRequestInterface $request, ResponseInterface $response): bool
    {
        if (
            strcasecmp($request->getHeaderLine('X-Requested-With'), 'XMLHttpRequest') === 0
            || $request->hasHeader('HX-Request')
            || !str_contains(strtolower($response->getHeaderLine('Content-Type')), 'text/html')
            || str_contains(strtolower($response->getHeaderLine('Content-Disposition')), 'attachment')
        ) {
            return false;
        }
        $path = $request->getUri()->getPath();
        foreach ($this->except as $pattern) {
            if (preg_match('~^' . str_replace('\\*', '.*', preg_quote($pattern, '~')) . '$~', $path) === 1) {
                return false;
            }
        }

        return true;
    }

    private function inject(ResponseInterface $response): ResponseInterface
    {
        $body = $response->getBody();
        if (!$body->isReadable()) {
            return $response;
        }
        if ($body->isSeekable()) {
            $body->rewind();
        }
        $html = $body->getContents();
        $position = strripos($html, '</body>');
        if ($position === false) {
            return $response;
        }

        $html = substr($html, 0, $position) . $this->debugBar->render() . substr($html, $position);

        return $response->withBody($this->streams->createStream($html))->withoutHeader('Content-Length');
    }
}

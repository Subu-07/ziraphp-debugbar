<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ZiraPHP\DebugBar\Collector\QueryCollector;
use ZiraPHP\DebugBar\Collector\TimeCollector;
use ZiraPHP\DebugBar\DebugBar;
use ZiraPHP\DebugBar\DebugBarMiddleware;

final class DebugBarMiddlewareTest extends TestCase
{
    private const PAGE = '<html><body><h1>Hi</h1><p>Use </BODY> carefully</p></body></html>';

    private QueryCollector $queries;

    private DebugBarMiddleware $middleware;

    protected function setUp(): void
    {
        $this->queries = new QueryCollector();
        $this->middleware = new DebugBarMiddleware(
            new DebugBar([new TimeCollector(), $this->queries]),
            new Psr17Factory(),
            ['/admin/reports/*', '/raw'],
        );
    }

    private function handler(ResponseInterface $response, ?\Closure $during = null): RequestHandlerInterface
    {
        return new class ($response, $during) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response, private ?\Closure $during)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                if ($this->during !== null) {
                    ($this->during)();
                }

                return $this->response;
            }
        };
    }

    private static function page(string $contentType = 'text/html; charset=utf-8'): ResponseInterface
    {
        return new Response(200, ['Content-Type' => $contentType, 'Content-Length' => '66'], self::PAGE);
    }

    public function testInjectsTheToolbarBeforeTheLastBodyTag(): void
    {
        $this->queries->record('stale query from an earlier request');
        $response = $this->middleware->process(
            new ServerRequest('GET', '/'),
            $this->handler(self::page(), fn () => $this->queries->record('select 1', [], 2.0)),
        );

        $body = (string) $response->getBody();
        self::assertStringStartsWith(
            '<html><body><h1>Hi</h1><p>Use </BODY> carefully</p><div id="zira-debugbar"',
            $body,
        );
        self::assertStringEndsWith('</div></body></html>', $body);
        self::assertSame(1, substr_count($body, 'id="zira-debugbar"'));
        self::assertFalse($response->hasHeader('Content-Length'));
        self::assertSame(1, $this->queries->count());

        $timing = $response->getHeaderLine('Server-Timing');
        self::assertStringStartsWith('total;dur=', $timing);
        self::assertStringContainsString('db;dur=2.0;desc="1 queries"', $timing);
    }

    /** @return iterable<string, array{ServerRequestInterface, ResponseInterface}> */
    public static function responsesWithoutToolbar(): iterable
    {
        yield 'json' => [new ServerRequest('GET', '/'), self::page('application/json')];
        yield 'no content type' => [new ServerRequest('GET', '/'), new Response(200, [], self::PAGE)];
        yield 'ajax' => [new ServerRequest('GET', '/', ['X-Requested-With' => 'xmlhttprequest']), self::page()];
        yield 'htmx' => [new ServerRequest('GET', '/', ['HX-Request' => 'true']), self::page()];
        yield 'download' => [
            new ServerRequest('GET', '/'),
            self::page()->withHeader('Content-Disposition', 'attachment; filename="page.html"'),
        ];
        yield 'excepted wildcard' => [new ServerRequest('GET', '/admin/reports/2026'), self::page()];
        yield 'excepted exact' => [new ServerRequest('GET', '/raw'), self::page()];
        yield 'no body tag' => [
            new ServerRequest('GET', '/'),
            new Response(200, ['Content-Type' => 'text/html'], '<p>fragment</p>'),
        ];
    }

    #[DataProvider('responsesWithoutToolbar')]
    public function testLeavesOtherResponsesAlone(ServerRequestInterface $request, ResponseInterface $original): void
    {
        $response = $this->middleware->process($request, $this->handler($original));

        self::assertStringNotContainsString('zira-debugbar', (string) $response->getBody());
        self::assertTrue($response->hasHeader('Server-Timing'));
    }

    public function testExceptPatternsMatchWholePaths(): void
    {
        $response = $this->middleware->process(new ServerRequest('GET', '/raw/data'), $this->handler(self::page()));

        self::assertStringContainsString('zira-debugbar', (string) $response->getBody());
    }

    public function testSkipsUnreadableBodies(): void
    {
        $resource = fopen('php://output', 'w');
        self::assertIsResource($resource);
        $stream = (new Psr17Factory())->createStreamFromResource($resource);
        $original = (new Response(200, ['Content-Type' => 'text/html']))->withBody($stream);

        $response = $this->middleware->process(new ServerRequest('GET', '/'), $this->handler($original));

        self::assertSame($stream, $response->getBody());
    }

    public function testReadsBodiesThatWereAlreadyRead(): void
    {
        $original = self::page();
        $original->getBody()->getContents();

        $response = $this->middleware->process(new ServerRequest('GET', '/'), $this->handler($original));

        self::assertStringStartsWith('<html><body><h1>Hi</h1>', (string) $response->getBody());
        self::assertStringContainsString('zira-debugbar', (string) $response->getBody());
    }
}

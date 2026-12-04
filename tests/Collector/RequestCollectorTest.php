<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Collector;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use ZiraPHP\Core\Routing\Router;
use ZiraPHP\DebugBar\Collector\RequestCollector;
use ZiraPHP\DebugBar\Html;

final class RequestCollectorTest extends TestCase
{
    public function testShowsTheRequestAndResponseWithSecretsMasked(): void
    {
        $request = (new ServerRequest('POST', 'https://user:pass@example.com/orders?page=2&api_token=abc', [
            'Accept' => 'text/html',
            'Authorization' => 'Bearer top-secret',
        ]))
            ->withQueryParams(['page' => '2', 'api_token' => 'abc', 'tags' => ['a', 'b']])
            ->withCookieParams(['PHPSESSID' => 'session-value']);
        $response = new Response(201, ['Content-Type' => 'text/html', 'Set-Cookie' => 'id=xyz']);

        $collector = new RequestCollector();
        $collector->collect($request, $response);
        $panel = $collector->renderPanel();

        self::assertSame('201', $collector->getBadge());
        self::assertFalse($collector->hasWarning());
        self::assertStringContainsString('https://example.com/orders', $panel);
        self::assertStringNotContainsString('pass@', $panel);
        self::assertStringContainsString('201 Created', $panel);
        self::assertStringContainsString('POST', $panel);
        self::assertStringContainsString('[&quot;a&quot;,&quot;b&quot;]', $panel);
        self::assertStringContainsString('Cookie: PHPSESSID', $panel);
        self::assertStringContainsString(Html::MASK, $panel);
        foreach (['top-secret', 'abc', 'session-value', 'xyz'] as $secret) {
            self::assertStringNotContainsString($secret, $panel);
        }
        self::assertStringContainsString('No route matched.', $panel);
    }

    public function testShowsTheMatchedRoute(): void
    {
        $router = new Router();
        $router->get('/users/{id}', ['UserController', 'show'])->name('users.show');

        $collector = new RequestCollector($router);
        $collector->collect(new ServerRequest('GET', '/users/7'), new Response());
        $panel = $collector->renderPanel();

        self::assertStringContainsString('users.show', $panel);
        self::assertStringContainsString('/users/{id}', $panel);
        self::assertStringContainsString('UserController::show', $panel);
        self::assertStringContainsString('Parameter: id', $panel);
    }

    public function testUnmatchedRoutesAndErrorsAreShown(): void
    {
        $router = new Router();
        $router->get('/', static fn (): string => 'home');

        $collector = new RequestCollector($router);
        $collector->collect(new ServerRequest('GET', '/missing'), new Response(404));

        self::assertStringContainsString('No route matched.', $collector->renderPanel());
        self::assertSame('404', $collector->getBadge());
        self::assertTrue($collector->hasWarning());
    }

    public function testResetClearsEverything(): void
    {
        $collector = new RequestCollector();
        $collector->collect(new ServerRequest('GET', '/?a=1'), new Response(500));
        $collector->reset();

        self::assertSame('', $collector->getBadge());
        self::assertFalse($collector->hasWarning());
        self::assertSame('request', $collector->getName());
        self::assertSame('Request', $collector->getTitle());
    }
}

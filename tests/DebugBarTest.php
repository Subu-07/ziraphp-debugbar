<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use ZiraPHP\DebugBar\Collector\LogCollector;
use ZiraPHP\DebugBar\Collector\QueryCollector;
use ZiraPHP\DebugBar\Collector\TimeCollector;
use ZiraPHP\DebugBar\DebugBar;
use ZiraPHP\DebugBar\Tests\Fixtures\FakeCollector;

final class DebugBarTest extends TestCase
{
    public function testManagesCollectors(): void
    {
        $logs = new LogCollector();
        $debugBar = new DebugBar([new TimeCollector(), $logs]);

        self::assertTrue($debugBar->hasCollector('logs'));
        self::assertFalse($debugBar->hasCollector('cache'));
        self::assertSame($logs, $debugBar->getCollector('logs'));
        self::assertNull($debugBar->getCollector('cache'));
        self::assertSame(['time', 'logs'], array_keys($debugBar->getCollectors()));

        $replacement = new LogCollector();
        $debugBar->addCollector($replacement);
        self::assertSame($replacement, $debugBar->getCollector('logs'));
        self::assertCount(2, $debugBar->getCollectors());
    }

    public function testResetsAndCollectsEveryCollector(): void
    {
        $fake = new FakeCollector();
        $debugBar = new DebugBar([$fake]);

        $debugBar->reset();
        $debugBar->collect(new ServerRequest('GET', '/'), new Response());

        self::assertSame(1, $fake->resets);
        self::assertSame(1, $fake->collects);
    }

    public function testMeasureUsesTheTimeCollector(): void
    {
        $time = new TimeCollector();
        $debugBar = new DebugBar([$time]);

        $result = new \stdClass();
        self::assertSame($result, $debugBar->measure('Work', static fn (): \stdClass => $result));
        self::assertSame('Work', $time->getMeasures()[0]['name']);

        self::assertSame($result, (new DebugBar())->measure('Work', static fn (): \stdClass => $result));
    }

    public function testBuildsTheServerTimingHeader(): void
    {
        $queries = new QueryCollector();
        $queries->record('select 1', [], 4.06);
        $fake = new FakeCollector();
        $fake->timing = [['name' => 'cache hits!', 'duration' => 1.0, 'description' => "say \"hi\"\n\\"]];
        $debugBar = new DebugBar([$queries, new LogCollector(), $fake]);

        self::assertSame(
            'db;dur=4.1;desc="1 queries", cachehits;dur=1.0;desc="say \"hi\"\\\\"',
            $debugBar->getServerTiming(),
        );

        $fake->timing = [['name' => '***', 'duration' => 2.0, 'description' => '']];
        self::assertSame('metric;dur=2.0;desc=""', (new DebugBar([$fake]))->getServerTiming());
        self::assertSame('', (new DebugBar([new LogCollector()]))->getServerTiming());
    }

    public function testRendersTheToolbar(): void
    {
        $fake = new FakeCollector();
        $fake->badge = '<b>3</b>';
        $fake->warning = true;
        $logs = new LogCollector();
        $debugBar = new DebugBar([$fake, $logs]);

        $html = $debugBar->render();

        self::assertStringStartsWith('<div id="zira-debugbar"', $html);
        self::assertStringEndsWith('</div>', $html);
        self::assertStringContainsString('<style>', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('<details class="zdb-tab zdb-warning" data-collector="fake">', $html);
        self::assertStringContainsString(
            'Fake &amp; friends <span class="zdb-badge">&lt;b&gt;3&lt;/b&gt;</span>',
            $html,
        );
        self::assertStringContainsString(
            '<div class="zdb-panel"><h3>Fake &amp; friends</h3><p>panel</p></div>',
            $html,
        );
        self::assertStringContainsString(
            '<details class="zdb-tab" data-collector="logs"><summary>Logs</summary>',
            $html,
        );
    }
}

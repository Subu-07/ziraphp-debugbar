<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Collector;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZiraPHP\DebugBar\Collector\TimeCollector;

final class TimeCollectorTest extends TestCase
{
    public function testMeasuresCallbacksAndReturnsTheirResult(): void
    {
        $time = new TimeCollector();

        $result = new \stdClass();

        self::assertSame($result, $time->measure('Answer', static fn (): \stdClass => $result));

        $measures = $time->getMeasures();
        self::assertCount(1, $measures);
        self::assertSame('Answer', $measures[0]['name']);
        self::assertGreaterThanOrEqual(0.0, $measures[0]['duration']);
        self::assertGreaterThanOrEqual(0.0, $measures[0]['offset']);
    }

    public function testStopsTheMeasureWhenTheCallbackThrows(): void
    {
        $time = new TimeCollector();

        try {
            $time->measure('Broken', static function (): int {
                throw new RuntimeException('no');
            });
        } catch (RuntimeException $exception) {
            self::assertSame('no', $exception->getMessage());
        }

        self::assertSame('Broken', $time->getMeasures()[0]['name']);
    }

    public function testStopMeasureWithoutStartDoesNothing(): void
    {
        $time = new TimeCollector();
        $time->stopMeasure('never started');

        self::assertSame([], $time->getMeasures());
    }

    public function testCollectStopsRunningMeasuresAndRecordsTotals(): void
    {
        $time = new TimeCollector();
        $time->startMeasure('Unfinished');
        $time->collect(new ServerRequest('GET', '/'), new Response());

        self::assertSame('Unfinished', $time->getMeasures()[0]['name']);
        self::assertGreaterThanOrEqual(0.0, $time->getDuration());
        self::assertMatchesRegularExpression('~^[\d.,]+ ms · [\d.,]+ (KB|MB)$~u', $time->getBadge());
        self::assertFalse($time->hasWarning());

        $panel = $time->renderPanel();
        self::assertStringContainsString('Handled in', $panel);
        self::assertStringContainsString('Peak memory', $panel);
        self::assertStringContainsString('Unfinished', $panel);
        self::assertStringNotContainsString('Since the request started', $panel);

        $timing = $time->getServerTiming();
        self::assertSame('total', $timing[0]['name']);
        self::assertSame(['name' => 'm0', 'description' => 'Unfinished'], [
            'name' => $timing[1]['name'],
            'description' => $timing[1]['description'],
        ]);
    }

    public function testUsesTheRequestStartTimeWhenAvailable(): void
    {
        $time = new TimeCollector();
        $request = new ServerRequest('GET', '/', [], null, '1.1', ['REQUEST_TIME_FLOAT' => microtime(true) - 2.0]);
        $time->reset();
        $time->collect($request, new Response());

        self::assertGreaterThanOrEqual(2000.0, $time->getDuration());
        self::assertStringContainsString('Since the request started', $time->renderPanel());
    }

    public function testIgnoresARequestTimeAfterTheStart(): void
    {
        $time = new TimeCollector();
        $request = new ServerRequest('GET', '/', [], null, '1.1', ['REQUEST_TIME_FLOAT' => microtime(true) + 60.0]);
        $time->collect($request, new Response());

        self::assertLessThan(60000.0, $time->getDuration());
    }

    public function testResetClearsMeasures(): void
    {
        $time = new TimeCollector();
        $time->measure('One', static fn (): null => null);
        $time->reset();

        self::assertSame([], $time->getMeasures());
        self::assertStringContainsString('No measurements', $time->renderPanel());
        self::assertSame('time', $time->getName());
        self::assertSame('Time', $time->getTitle());
    }
}

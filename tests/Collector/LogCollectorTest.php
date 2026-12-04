<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Collector;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZiraPHP\DebugBar\Collector\LogCollector;

final class LogCollectorTest extends TestCase
{
    public function testRecordsMessagesWithPlaceholdersReplaced(): void
    {
        $logs = new LogCollector();
        $logs->info('User {name} logged in from {ip}', ['name' => 'Ada', 'ip' => '10.0.0.1', 'id' => 7]);
        $logs->debug('Plain message');
        $logs->collect(new ServerRequest('GET', '/'), new Response());

        $records = $logs->getRecords();
        self::assertSame('info', $records[0]['level']);
        self::assertSame('User Ada logged in from 10.0.0.1', $records[0]['message']);
        self::assertSame('{"name":"Ada","ip":"10.0.0.1","id":"7"}', $records[0]['context']);
        self::assertSame('', $records[1]['context']);
        self::assertSame('2', $logs->getBadge());
        self::assertFalse($logs->hasWarning());
    }

    public function testWarningsAndAboveAreHighlighted(): void
    {
        $logs = new LogCollector();
        $logs->error('Payment failed', ['exception' => new RuntimeException('Card declined')]);

        self::assertTrue($logs->hasWarning());
        $panel = $logs->renderPanel();
        self::assertStringContainsString('class="zdb-warn"', $panel);
        self::assertStringContainsString('RuntimeException', $panel);
    }

    public function testEscapesMessages(): void
    {
        $logs = new LogCollector();
        $logs->notice('<script>alert(1)</script>');

        self::assertStringContainsString('&lt;script&gt;', $logs->renderPanel());
        self::assertStringNotContainsString('<script>', $logs->renderPanel());
    }

    public function testKeepsAtMostMaxRecords(): void
    {
        $logs = new LogCollector();
        for ($i = 0; $i < LogCollector::MAX_RECORDS + 3; ++$i) {
            $logs->info('Message');
        }

        self::assertCount(LogCollector::MAX_RECORDS, $logs->getRecords());
        self::assertSame((string) (LogCollector::MAX_RECORDS + 3), $logs->getBadge());
        self::assertStringContainsString('3 more messages were not kept.', $logs->renderPanel());
    }

    public function testResetClearsRecords(): void
    {
        $logs = new LogCollector();
        $logs->warning('Careful');
        $logs->reset();

        self::assertSame([], $logs->getRecords());
        self::assertSame('', $logs->getBadge());
        self::assertStringContainsString('Nothing was logged.', $logs->renderPanel());
        self::assertSame('logs', $logs->getName());
        self::assertSame('Logs', $logs->getTitle());
    }
}

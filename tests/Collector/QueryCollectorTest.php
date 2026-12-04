<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Collector;

use PHPUnit\Framework\TestCase;
use ZiraPHP\DebugBar\Collector\QueryCollector;

final class QueryCollectorTest extends TestCase
{
    public function testRecordsQueries(): void
    {
        $queries = new QueryCollector();
        $queries->record('select * from users where id = ?', [7], 1.5);
        $queries->record('select * from posts', [], 2.5, 'reporting', true);

        self::assertSame(2, $queries->count());
        self::assertSame(4.0, $queries->getDuration());
        self::assertSame([], $queries->getDuplicates());
        self::assertFalse($queries->hasWarning());
        self::assertStringStartsWith('2 · ', $queries->getBadge());

        $panel = $queries->renderPanel();
        self::assertStringContainsString('select * from users where id = ?', $panel);
        self::assertStringContainsString('[&quot;7&quot;]', $panel);
        self::assertStringContainsString('reporting (replica)', $panel);

        self::assertSame(
            [['name' => 'db', 'duration' => 4.0, 'description' => '2 queries']],
            $queries->getServerTiming(),
        );
    }

    public function testFlagsRepeatedStatements(): void
    {
        $queries = new QueryCollector();
        foreach ([1, 2, 3] as $id) {
            $queries->record('select * from comments where post_id = ?', [$id], 0.5);
        }
        $queries->record('select * from posts', [], 0.5);

        self::assertSame(['select * from comments where post_id = ?' => 3], $queries->getDuplicates());
        self::assertTrue($queries->hasWarning());
        $panel = $queries->renderPanel();
        self::assertSame(3, substr_count($panel, 'class="zdb-warn"'));
        self::assertStringContainsString('1 statement(s) ran more than once', $panel);
    }

    public function testListenerReadsQueryEvents(): void
    {
        $queries = new QueryCollector();
        $listener = $queries->listener();
        $listener(new class () {
            public string $sql = 'update users set name = ?';

            /** @var array<string, string> */
            public array $bindings = ['name' => 'Ada'];

            public float $milliseconds = 3.25;

            public string $connectionName = 'main';

            public bool $onReplica = false;
        });
        $listener(new \stdClass());

        self::assertSame(2, $queries->count());
        self::assertSame(3.25, $queries->getDuration());
        $panel = $queries->renderPanel();
        self::assertStringContainsString('update users set name = ?', $panel);
        self::assertStringContainsString('[&quot;Ada&quot;]', $panel);
        self::assertStringContainsString('main', $panel);
    }

    public function testKeepsAtMostMaxQueriesButCountsAll(): void
    {
        $queries = new QueryCollector();
        for ($i = 0; $i < QueryCollector::MAX_QUERIES + 2; ++$i) {
            $queries->record('select ' . $i, [], 1.0);
        }

        self::assertSame(QueryCollector::MAX_QUERIES + 2, $queries->count());
        self::assertSame((float) (QueryCollector::MAX_QUERIES + 2), $queries->getDuration());
        self::assertStringContainsString('2 more queries were not kept.', $queries->renderPanel());
    }

    public function testResetClearsQueries(): void
    {
        $queries = new QueryCollector();
        $queries->record('select 1');
        $queries->reset();

        self::assertSame(0, $queries->count());
        self::assertSame('', $queries->getBadge());
        self::assertSame([], $queries->getServerTiming());
        self::assertStringContainsString('No queries.', $queries->renderPanel());
        self::assertSame('queries', $queries->getName());
        self::assertSame('Queries', $queries->getTitle());
    }
}

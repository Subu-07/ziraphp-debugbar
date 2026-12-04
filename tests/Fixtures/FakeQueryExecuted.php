<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Fixtures;

/** Stands in for ziraphp/orm's QueryExecuted event. */
final class FakeQueryExecuted
{
    /** @param list<mixed> $bindings */
    public function __construct(
        public readonly string $sql,
        public readonly array $bindings,
        public readonly float $milliseconds,
        public readonly string $connectionName,
        public readonly bool $onReplica,
    ) {
    }
}

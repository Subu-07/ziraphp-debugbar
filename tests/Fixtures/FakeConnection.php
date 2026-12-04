<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Fixtures;

use Closure;

/** Stands in for ziraphp/orm's Connection. */
final class FakeConnection
{
    /** @var list<Closure(object): void> */
    public array $listeners = [];

    public function __construct(public readonly string $name)
    {
    }

    /** @param Closure(object): void $listener */
    public function listen(Closure $listener): void
    {
        $this->listeners[] = $listener;
    }

    /** @param list<mixed> $bindings */
    public function run(string $sql, array $bindings, float $milliseconds): void
    {
        $event = new FakeQueryExecuted($sql, $bindings, $milliseconds, $this->name, false);
        foreach ($this->listeners as $listener) {
            $listener($event);
        }
    }
}

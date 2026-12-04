<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Fixtures;

/** Stands in for ziraphp/orm's ConnectionManager. */
final class FakeConnectionManager
{
    /** @var array<string, FakeConnection> */
    public array $connections;

    public function __construct()
    {
        $this->connections = ['main' => new FakeConnection('main'), 'reporting' => new FakeConnection('reporting')];
    }

    /** @return list<string> */
    public function names(): array
    {
        return array_keys($this->connections);
    }

    public function connection(string $name): FakeConnection
    {
        return $this->connections[$name];
    }
}

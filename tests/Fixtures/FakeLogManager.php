<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Fixtures;

use Monolog\Logger;

/** Stands in for ziraphp/logging's LogManager. */
final class FakeLogManager
{
    /** @var array<string, Logger> */
    private array $channels;

    public function __construct()
    {
        $this->channels = ['app' => new Logger('app'), 'audit' => new Logger('audit')];
    }

    /** @return list<string> */
    public function getChannelNames(): array
    {
        return array_keys($this->channels);
    }

    public function channel(string $name): Logger
    {
        return $this->channels[$name];
    }
}

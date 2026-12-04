<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

/** A collector that contributes metrics to the Server-Timing response header. */
interface ServerTimingInterface
{
    /** @return list<array{name: string, duration: float, description: string}> Durations in milliseconds. */
    public function getServerTiming(): array;
}

<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Tests\Fixtures;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\DebugBar\Collector\CollectorInterface;
use ZiraPHP\DebugBar\Collector\ServerTimingInterface;

final class FakeCollector implements CollectorInterface, ServerTimingInterface
{
    public int $resets = 0;

    public int $collects = 0;

    public string $badge = '';

    public bool $warning = false;

    /** @var list<array{name: string, duration: float, description: string}> */
    public array $timing = [];

    public function getName(): string
    {
        return 'fake';
    }

    public function getTitle(): string
    {
        return 'Fake & friends';
    }

    public function reset(): void
    {
        ++$this->resets;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
        ++$this->collects;
    }

    public function getBadge(): string
    {
        return $this->badge;
    }

    public function hasWarning(): bool
    {
        return $this->warning;
    }

    public function renderPanel(): string
    {
        return '<p>panel</p>';
    }

    public function getServerTiming(): array
    {
        return $this->timing;
    }
}

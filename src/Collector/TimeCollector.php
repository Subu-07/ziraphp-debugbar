<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\DebugBar\Html;

/**
 * Request duration, memory, and your own measurements:
 *
 *     $time->measure('Build report', fn () => $reports->build());
 *
 *     $time->startMeasure('Import');
 *     // ...
 *     $time->stopMeasure('Import');
 */
final class TimeCollector implements CollectorInterface, ServerTimingInterface
{
    private float $start;

    private float $total = 0.0;

    private ?float $sinceRequest = null;

    private int $memory = 0;

    /** @var array<string, float> */
    private array $running = [];

    /** @var list<array{name: string, offset: float, duration: float}> */
    private array $measures = [];

    public function __construct()
    {
        $this->start = microtime(true);
    }

    public function getName(): string
    {
        return 'time';
    }

    public function getTitle(): string
    {
        return 'Time';
    }

    public function reset(): void
    {
        $this->start = microtime(true);
        $this->total = 0.0;
        $this->sinceRequest = null;
        $this->memory = 0;
        $this->running = [];
        $this->measures = [];
    }

    public function startMeasure(string $name): void
    {
        $this->running[$name] = microtime(true);
    }

    public function stopMeasure(string $name): void
    {
        $started = $this->running[$name] ?? null;
        if ($started === null) {
            return;
        }
        unset($this->running[$name]);
        $this->measures[] = [
            'name' => $name,
            'offset' => ($started - $this->start) * 1000.0,
            'duration' => (microtime(true) - $started) * 1000.0,
        ];
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function measure(string $name, callable $callback): mixed
    {
        $this->startMeasure($name);
        try {
            return $callback();
        } finally {
            $this->stopMeasure($name);
        }
    }

    /** @return list<array{name: string, offset: float, duration: float}> Milliseconds. */
    public function getMeasures(): array
    {
        return $this->measures;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
        foreach (array_keys($this->running) as $name) {
            $this->stopMeasure($name);
        }
        $now = microtime(true);
        $this->total = ($now - $this->start) * 1000.0;
        $requestTime = $request->getServerParams()['REQUEST_TIME_FLOAT'] ?? null;
        $this->sinceRequest = is_float($requestTime) && $requestTime <= $this->start
            ? ($now - $requestTime) * 1000.0
            : null;
        $this->memory = memory_get_peak_usage(true);
    }

    /** Milliseconds from the start of the request (or of the middleware) to the response. */
    public function getDuration(): float
    {
        return $this->sinceRequest ?? $this->total;
    }

    public function getBadge(): string
    {
        return Html::milliseconds($this->getDuration()) . ' · ' . Html::bytes($this->memory);
    }

    public function hasWarning(): bool
    {
        return false;
    }

    public function renderPanel(): string
    {
        $rows = ['Handled in' => Html::milliseconds($this->total)];
        if ($this->sinceRequest !== null) {
            $rows['Since the request started'] = Html::milliseconds($this->sinceRequest);
        }
        $rows['Peak memory'] = Html::bytes($this->memory);

        $measures = [];
        foreach ($this->measures as $measure) {
            $measures[] = [
                $measure['name'],
                '+' . Html::milliseconds($measure['offset']),
                Html::milliseconds($measure['duration']),
            ];
        }

        return Html::table($rows)
            . '<h4>Measurements</h4>'
            . Html::grid(['Name', 'Started', 'Took'], $measures, 'No measurements. Use TimeCollector::measure().');
    }

    public function getServerTiming(): array
    {
        $timing = [['name' => 'total', 'duration' => $this->getDuration(), 'description' => 'Total']];
        foreach ($this->measures as $index => $measure) {
            $timing[] = ['name' => 'm' . $index, 'duration' => $measure['duration'], 'description' => $measure['name']];
        }

        return $timing;
    }
}

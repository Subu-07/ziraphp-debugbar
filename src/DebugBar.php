<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\DebugBar\Collector\CollectorInterface;
use ZiraPHP\DebugBar\Collector\ServerTimingInterface;
use ZiraPHP\DebugBar\Collector\TimeCollector;

/**
 * The collectors for the current request and the toolbar that shows them.
 *
 *     $debugBar->measure('Build report', fn () => $reports->build());
 *     $debugBar->addCollector(new MyCacheCollector());
 */
final class DebugBar
{
    /** @var array<string, CollectorInterface> */
    private array $collectors = [];

    /** @param iterable<CollectorInterface> $collectors */
    public function __construct(iterable $collectors = [])
    {
        foreach ($collectors as $collector) {
            $this->addCollector($collector);
        }
    }

    /** Add a collector, replacing any with the same name. */
    public function addCollector(CollectorInterface $collector): void
    {
        $this->collectors[$collector->getName()] = $collector;
    }

    public function hasCollector(string $name): bool
    {
        return isset($this->collectors[$name]);
    }

    public function getCollector(string $name): ?CollectorInterface
    {
        return $this->collectors[$name] ?? null;
    }

    /** @return array<string, CollectorInterface> */
    public function getCollectors(): array
    {
        return $this->collectors;
    }

    /**
     * Time $callback in the Time tab. Without a time collector it just runs.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function measure(string $name, callable $callback): mixed
    {
        $time = $this->collectors['time'] ?? null;

        return $time instanceof TimeCollector ? $time->measure($name, $callback) : $callback();
    }

    public function reset(): void
    {
        foreach ($this->collectors as $collector) {
            $collector->reset();
        }
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
        foreach ($this->collectors as $collector) {
            $collector->collect($request, $response);
        }
    }

    /** The Server-Timing header value, e.g. 'total;dur=12.3;desc="Total", db;dur=4.1;desc="3 queries"'. */
    public function getServerTiming(): string
    {
        $metrics = [];
        foreach ($this->collectors as $collector) {
            if (!$collector instanceof ServerTimingInterface) {
                continue;
            }
            foreach ($collector->getServerTiming() as $metric) {
                $name = (string) preg_replace('~[^A-Za-z0-9_-]~', '', $metric['name']);
                $description = (string) preg_replace('~[\x00-\x1F\x7F]~', '', $metric['description']);
                $metrics[] = sprintf(
                    '%s;dur=%.1F;desc="%s"',
                    $name === '' ? 'metric' : $name,
                    $metric['duration'],
                    str_replace(['\\', '"'], ['\\\\', '\\"'], $description),
                );
            }
        }

        return implode(', ', $metrics);
    }

    /** The toolbar's HTML, self-contained and without JavaScript. */
    public function render(): string
    {
        $tabs = '';
        foreach ($this->collectors as $name => $collector) {
            $badge = $collector->getBadge();
            $tabs .= sprintf(
                '<details class="zdb-tab%s" data-collector="%s"><summary>%s%s</summary>'
                . '<div class="zdb-panel"><h3>%s</h3>%s</div></details>',
                $collector->hasWarning() ? ' zdb-warning' : '',
                Html::e($name),
                Html::e($collector->getTitle()),
                $badge === '' ? '' : ' <span class="zdb-badge">' . Html::e($badge) . '</span>',
                Html::e($collector->getTitle()),
                $collector->renderPanel(),
            );
        }

        return '<div id="zira-debugbar" role="complementary" aria-label="Debug bar">'
            . '<style>' . self::css() . '</style>'
            . '<details class="zdb-toggle" open><summary title="Show or hide the debug bar">ZiraPHP</summary>'
            . '<div class="zdb-tabs">' . $tabs . '</div></details></div>';
    }

    private static function css(): string
    {
        return <<<'CSS'
            #zira-debugbar{position:fixed;left:0;right:0;bottom:0;z-index:2147483000;
            font:12px/1.4 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;color:#e4e7eb;text-align:left}
            #zira-debugbar *{box-sizing:border-box}
            #zira-debugbar details>summary{list-style:none;cursor:pointer;user-select:none}
            #zira-debugbar details>summary::-webkit-details-marker{display:none}
            #zira-debugbar .zdb-toggle{display:flex;align-items:stretch;background:#1a1e23;border-top:2px solid #d64545}
            #zira-debugbar .zdb-toggle:not([open]){display:inline-flex;border-top-right-radius:6px}
            #zira-debugbar .zdb-toggle>summary{padding:6px 10px;font-weight:700;color:#fff;background:#d64545}
            #zira-debugbar .zdb-tabs{display:flex;flex-wrap:wrap}
            #zira-debugbar .zdb-tab>summary{padding:6px 10px;border-right:1px solid #2c3238}
            #zira-debugbar .zdb-tab[open]>summary,#zira-debugbar .zdb-tab>summary:hover{background:#2c3238}
            #zira-debugbar .zdb-badge{display:inline-block;margin-left:4px;padding:0 6px;border-radius:9px;
            background:#3e4c59;color:#fff}
            #zira-debugbar .zdb-warning .zdb-badge{background:#d64545}
            #zira-debugbar .zdb-panel{position:fixed;left:0;right:0;bottom:31px;max-height:60vh;overflow:auto;
            padding:12px 16px;background:#111418;border-top:1px solid #2c3238;box-shadow:0 -8px 24px rgba(0,0,0,.35)}
            #zira-debugbar h3{margin:0 0 8px;font-size:14px;color:#fff}
            #zira-debugbar h4{margin:14px 0 6px;font-size:12px;color:#9aa5b1;text-transform:uppercase;
            letter-spacing:.04em}
            #zira-debugbar table{width:100%;border-collapse:collapse}
            #zira-debugbar th,#zira-debugbar td{padding:4px 8px;border-top:1px solid #2c3238;vertical-align:top;
            text-align:left;word-break:break-word}
            #zira-debugbar th{width:24%;color:#9aa5b1;font-weight:500}
            #zira-debugbar .zdb-grid th{width:auto}
            #zira-debugbar td{font-family:ui-monospace,Consolas,monospace;white-space:pre-wrap}
            #zira-debugbar .zdb-warn td{color:#ffb4b4}
            #zira-debugbar .zdb-empty{color:#9aa5b1;margin:4px 0}
            #zira-debugbar .zdb-note{color:#f7c948;margin:6px 0}
            CSS;
    }
}

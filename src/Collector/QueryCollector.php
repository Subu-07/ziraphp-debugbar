<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use ZiraPHP\DebugBar\Html;

/**
 * Database queries run during the request, with their timing. Statements
 * that ran more than once are flagged, which usually means an N+1 query.
 * The service provider connects it to ziraphp/orm automatically.
 */
final class QueryCollector implements CollectorInterface, ServerTimingInterface
{
    public const MAX_QUERIES = 500;

    /** @var list<array{sql: string, bindings: string, milliseconds: float, connection: string, replica: bool}> */
    private array $queries = [];

    private int $dropped = 0;

    private float $total = 0.0;

    /** @param list<mixed> $bindings */
    public function record(
        string $sql,
        array $bindings = [],
        float $milliseconds = 0.0,
        string $connection = 'default',
        bool $replica = false,
    ): void {
        $this->total += $milliseconds;
        if (count($this->queries) >= self::MAX_QUERIES) {
            ++$this->dropped;

            return;
        }
        $this->queries[] = [
            'sql' => $sql,
            'bindings' => $bindings === [] ? '' : Html::export(array_map(
                static fn (mixed $value): string => Html::export($value, 100),
                $bindings,
            ), 500),
            'milliseconds' => $milliseconds,
            'connection' => $connection,
            'replica' => $replica,
        ];
    }

    /**
     * A listener for ziraphp/orm's Connection::listen(), which passes a
     * QueryExecuted event.
     *
     * @return Closure(object): void
     */
    public function listener(): Closure
    {
        return function (object $event): void {
            $values = get_object_vars($event);
            $sql = $values['sql'] ?? null;
            $bindings = $values['bindings'] ?? null;
            $milliseconds = $values['milliseconds'] ?? null;
            $connection = $values['connectionName'] ?? null;
            $this->record(
                is_string($sql) ? $sql : '',
                is_array($bindings) ? array_values($bindings) : [],
                is_float($milliseconds) || is_int($milliseconds) ? (float) $milliseconds : 0.0,
                is_string($connection) ? $connection : 'default',
                ($values['onReplica'] ?? false) === true,
            );
        };
    }

    public function count(): int
    {
        return count($this->queries) + $this->dropped;
    }

    /** Milliseconds spent in queries. */
    public function getDuration(): float
    {
        return $this->total;
    }

    /** @return array<string, int> SQL => times run, for statements that ran more than once. */
    public function getDuplicates(): array
    {
        $counts = array_count_values(array_column($this->queries, 'sql'));

        return array_filter($counts, static fn (int $count): bool => $count > 1);
    }

    public function getName(): string
    {
        return 'queries';
    }

    public function getTitle(): string
    {
        return 'Queries';
    }

    public function reset(): void
    {
        $this->queries = [];
        $this->dropped = 0;
        $this->total = 0.0;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
    }

    public function getBadge(): string
    {
        $count = $this->count();

        return $count === 0 ? '' : $count . ' · ' . Html::milliseconds($this->total);
    }

    public function hasWarning(): bool
    {
        return $this->getDuplicates() !== [];
    }

    public function renderPanel(): string
    {
        $duplicates = $this->getDuplicates();
        $rows = [];
        $classes = [];
        foreach ($this->queries as $query) {
            $rows[] = [
                $query['sql'],
                $query['bindings'],
                Html::milliseconds($query['milliseconds']),
                $query['connection'] . ($query['replica'] ? ' (replica)' : ''),
            ];
            $classes[] = isset($duplicates[$query['sql']]) ? 'zdb-warn' : '';
        }

        $notes = '';
        if ($duplicates !== []) {
            $notes .= sprintf(
                '<p class="zdb-note">%d statement(s) ran more than once; consider eager loading or caching.</p>',
                count($duplicates),
            );
        }
        if ($this->dropped > 0) {
            $notes .= '<p class="zdb-empty">' . Html::e($this->dropped) . ' more queries were not kept.</p>';
        }

        return Html::table([
            'Queries' => $this->count(),
            'Total time' => Html::milliseconds($this->total),
        ]) . $notes . Html::grid(['SQL', 'Bindings', 'Took', 'Connection'], $rows, 'No queries.', $classes);
    }

    public function getServerTiming(): array
    {
        if ($this->count() === 0) {
            return [];
        }

        return [[
            'name' => 'db',
            'duration' => $this->total,
            'description' => $this->count() . ' queries',
        ]];
    }
}

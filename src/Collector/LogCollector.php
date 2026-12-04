<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar\Collector;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use ZiraPHP\DebugBar\Html;

/**
 * Log messages written during the request. It is a PSR-3 logger, so it can
 * be added to any logging setup; the service provider connects it to
 * ziraphp/logging and Monolog automatically.
 */
final class LogCollector extends AbstractLogger implements CollectorInterface
{
    public const MAX_RECORDS = 500;

    private const WARNING_LEVELS = [
        LogLevel::WARNING, LogLevel::ERROR, LogLevel::CRITICAL, LogLevel::ALERT, LogLevel::EMERGENCY,
    ];

    /** @var list<array{level: string, message: string, context: string}> */
    private array $records = [];

    private int $dropped = 0;

    /** @param array<array-key, mixed> $context */
    public function log(mixed $level, string|Stringable $message, array $context = []): void
    {
        if (count($this->records) >= self::MAX_RECORDS) {
            ++$this->dropped;

            return;
        }
        $level = is_string($level) ? strtolower($level) : Html::export($level);
        $this->records[] = [
            'level' => $level,
            'message' => self::interpolate((string) $message, $context),
            'context' => $context === [] ? '' : Html::export(array_map(
                static fn (mixed $value): string => Html::export($value, 100),
                $context,
            ), 500),
        ];
    }

    /** @return list<array{level: string, message: string, context: string}> */
    public function getRecords(): array
    {
        return $this->records;
    }

    public function getName(): string
    {
        return 'logs';
    }

    public function getTitle(): string
    {
        return 'Logs';
    }

    public function reset(): void
    {
        $this->records = [];
        $this->dropped = 0;
    }

    public function collect(ServerRequestInterface $request, ResponseInterface $response): void
    {
    }

    public function getBadge(): string
    {
        $count = count($this->records) + $this->dropped;

        return $count === 0 ? '' : (string) $count;
    }

    public function hasWarning(): bool
    {
        foreach ($this->records as $record) {
            if (in_array($record['level'], self::WARNING_LEVELS, true)) {
                return true;
            }
        }

        return false;
    }

    public function renderPanel(): string
    {
        $rows = [];
        $classes = [];
        foreach ($this->records as $record) {
            $rows[] = [$record['level'], $record['message'], $record['context']];
            $classes[] = in_array($record['level'], self::WARNING_LEVELS, true) ? 'zdb-warn' : '';
        }
        $more = $this->dropped > 0
            ? '<p class="zdb-empty">' . Html::e($this->dropped) . ' more messages were not kept.</p>'
            : '';

        return Html::grid(['Level', 'Message', 'Context'], $rows, 'Nothing was logged.', $classes) . $more;
    }

    /** @param array<array-key, mixed> $context */
    private static function interpolate(string $message, array $context): string
    {
        if (!str_contains($message, '{')) {
            return $message;
        }
        $replacements = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value === null || $value instanceof Stringable) {
                $replacements['{' . $key . '}'] = Html::export($value instanceof Stringable ? (string) $value : $value);
            }
        }

        return strtr($message, $replacements);
    }
}

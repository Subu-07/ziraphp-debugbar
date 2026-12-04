<?php

declare(strict_types=1);

namespace ZiraPHP\DebugBar;

/** @internal HTML helpers for panels. */
final class Html
{
    public const MASK = '********';

    /** Header and parameter names containing these are masked. */
    public const SENSITIVE = [
        'authorization', 'cookie', 'token', 'secret', 'password', 'passwd', 'key', 'session', 'csrf',
    ];

    public static function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * A two-column table of name => value.
     *
     * @param array<array-key, string|int|float|null> $rows
     */
    public static function table(array $rows, string $empty = 'None'): string
    {
        if ($rows === []) {
            return '<p class="zdb-empty">' . self::e($empty) . '</p>';
        }
        $html = '';
        foreach ($rows as $name => $value) {
            $html .= '<tr><th>' . self::e($name) . '</th><td>' . self::e($value) . '</td></tr>';
        }

        return '<table>' . $html . '</table>';
    }

    /**
     * A table with a header row. Cells are escaped.
     *
     * @param list<string> $headings
     * @param list<list<string|int|float|null>> $rows
     * @param list<string> $rowClasses
     */
    public static function grid(array $headings, array $rows, string $empty = 'None', array $rowClasses = []): string
    {
        if ($rows === []) {
            return '<p class="zdb-empty">' . self::e($empty) . '</p>';
        }
        $html = '<tr>';
        foreach ($headings as $heading) {
            $html .= '<th>' . self::e($heading) . '</th>';
        }
        $html .= '</tr>';
        foreach ($rows as $index => $row) {
            $rowClass = array_key_exists($index, $rowClasses) ? $rowClasses[$index] : '';
            $class = $rowClass === '' ? '' : ' class="' . self::e($rowClass) . '"';
            $html .= '<tr' . $class . '>';
            foreach ($row as $cell) {
                $html .= '<td>' . self::e($cell) . '</td>';
            }
            $html .= '</tr>';
        }

        return '<table class="zdb-grid">' . $html . '</table>';
    }

    public static function sensitive(string $name): bool
    {
        $name = strtolower($name);
        foreach (self::SENSITIVE as $word) {
            if (str_contains($name, $word)) {
                return true;
            }
        }

        return false;
    }

    /** A short, single-line description of any value. */
    public static function export(mixed $value, int $limit = 200): string
    {
        $text = match (true) {
            is_string($value) => $value,
            is_int($value), is_float($value) => (string) $value,
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            is_object($value) && !$value instanceof \JsonSerializable && !$value instanceof \Stringable
                => $value::class,
            default => (string) json_encode(
                $value instanceof \Stringable ? (string) $value : $value,
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR,
            ),
        };

        return strlen($text) > $limit ? substr($text, 0, $limit) . '…' : $text;
    }

    public static function milliseconds(float $milliseconds): string
    {
        return $milliseconds >= 1000.0
            ? number_format($milliseconds / 1000.0, 2) . ' s'
            : number_format($milliseconds, $milliseconds < 10.0 ? 2 : 1) . ' ms';
    }

    public static function bytes(int $bytes): string
    {
        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1) . ' MB'
            : number_format($bytes / 1024, 1) . ' KB';
    }
}

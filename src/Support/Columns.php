<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Rows the guide adds to the app's own tables (modules, permissions, activity
 * logs) must satisfy columns the guide does not know about. This fills every
 * column that is required and has no default with a plain value of its type,
 * so an extra "display_name NOT NULL" never stops the install.
 */
final class Columns
{
    /** @var array<string,array<int,array<string,mixed>>> */
    private static array $columns = [];

    /**
     * $row plus a value for each required column it leaves out.
     *
     * @param  array<string,mixed>  $row
     * @return array<string,mixed>
     */
    public static function complete(string $table, array $row): array
    {
        foreach (self::columns($table) as $column) {
            $name = (string) $column['name'];

            if (array_key_exists($name, $row) || $column['nullable'] || $column['default'] !== null || ! empty($column['auto_increment']) || ! empty($column['generation'])) {
                continue;
            }

            $row[$name] = self::valueFor($name, strtolower((string) ($column['type_name'] ?? $column['type'] ?? '')), $row);
        }

        return $row;
    }

    /** @return array<int,array<string,mixed>> */
    private static function columns(string $table): array
    {
        if (! isset(self::$columns[$table])) {
            try {
                self::$columns[$table] = Schema::getColumns($table);
            } catch (Throwable) {
                return [];
            }
        }

        return self::$columns[$table];
    }

    private static function valueFor(string $name, string $type, array $row): mixed
    {
        return match (true) {
            str_contains($type, 'bool') || ($type === 'tinyint' && preg_match('/^(is|has|can)_/', $name)) => ! preg_match('/^(is_)?(hidden|disabled|deleted|locked|system)$/', $name),
            (bool) preg_match('/int|serial|decimal|numeric|real|double|float/', $type) => 0,
            (bool) preg_match('/timestamp|datetime|date/', $type) => now(),
            str_contains($type, 'time') => '00:00:00',
            (bool) preg_match('/json/', $type) => '[]',
            str_contains($type, 'uuid') => (string) Str::uuid(),
            // Text: a readable value from the row (display names, labels, titles)
            default => (string) ($row['name'] ?? $row['title'] ?? $row['label'] ?? $row['message'] ?? ''),
        };
    }

    public static function forget(): void
    {
        self::$columns = [];
    }
}

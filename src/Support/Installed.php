<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Whether the guide's tables are there yet. The package can be installed and
 * the app running before migrations have run (a new image starts before its
 * migrate job, for example), and the guide must then stay out of the way
 * instead of breaking the app's pages.
 *
 * A table that exists is remembered until the next migration runs (migrate:fresh
 * drops it); a missing one is asked again next time, so the guide appears as soon
 * as migrations run.
 */
final class Installed
{
    /** @var array<string,true> */
    private static array $present = [];

    public static function has(string $table): bool
    {
        if (isset(self::$present[$table])) {
            return true;
        }

        try {
            if (Schema::hasTable($table)) {
                return self::$present[$table] = true;
            }
        } catch (Throwable) {
            // No database yet (image build, package:discover) or it is down: act as not installed
        }

        return false;
    }

    /** @var array<string,true> */
    private static array $columns = [];

    /** A column that exists is remembered, like tables. */
    public static function column(string $table, string $column): bool
    {
        if (isset(self::$columns["{$table}.{$column}"])) {
            return true;
        }

        try {
            if (self::has($table) && Schema::hasColumn($table, $column)) {
                return self::$columns["{$table}.{$column}"] = true;
            }
        } catch (Throwable) {
            // As for tables
        }

        return false;
    }

    /** The reading tables: chapters, pages and pictures. */
    public static function guide(): bool
    {
        return self::has('guide_pages') && self::has('guide_chapters') && self::has('guide_media');
    }

    /**
     * Runs the guide's own reads inside a savepoint when the app has a transaction open,
     * so a failing guide query never aborts the app's transaction (PostgreSQL does that).
     */
    public static function isolated(callable $work): mixed
    {
        $db = DB::connection();

        return $db->transactionLevel() > 0 ? $db->transaction($work) : $work();
    }

    /** Forget what was seen (tests that drop tables). */
    public static function forget(): void
    {
        self::$present = [];
        self::$columns = [];
        Columns::forget();
    }
}

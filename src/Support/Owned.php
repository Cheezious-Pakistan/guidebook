<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the guide itself added to the app's own tables (permissions, modules),
 * kept in guide_owned, so uninstalling removes exactly that and nothing the app
 * already had under the same name.
 *
 * Installs from before 0.4.1 have no guide_owned table: tracking() is false and
 * callers fall back to treating the guide's names as the guide's.
 */
final class Owned
{
    public const TABLE = 'guide_owned';

    public static function tracking(): bool
    {
        return Installed::has(self::TABLE);
    }

    public static function add(string $kind, string $key): void
    {
        if (self::tracking()) {
            DB::table(self::TABLE)->insertOrIgnore(['kind' => $kind, 'key' => $key, 'created_at' => now()]);
        }
    }

    /** True or false while tracking; null for an install that does not track. */
    public static function has(string $kind, string $key): ?bool
    {
        return self::tracking() ? DB::table(self::TABLE)->where('kind', $kind)->where('key', $key)->exists() : null;
    }

    public static function create(): void
    {
        if (! Schema::hasTable(self::TABLE)) {
            Schema::create(self::TABLE, function ($table) {
                $table->id();
                $table->string('kind', 32);
                $table->string('key', 191);
                $table->timestamp('created_at')->nullable();
                $table->unique(['kind', 'key']);
            });
        }

        Installed::forget();
    }

    public static function drop(): void
    {
        try {
            Schema::dropIfExists(self::TABLE);
        } finally {
            Installed::forget();
        }
    }
}

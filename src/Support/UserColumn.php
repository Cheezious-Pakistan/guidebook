<?php

namespace Cheezious\Guide\Support;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;

/**
 * "Who did this" columns in the guide's tables, shaped like the app's user key.
 *
 * When the users table is in the same database the column copies its key's
 * real type (big or small integer, UUID, ULID, text) and gets a foreign key;
 * deleting a user keeps the guide's rows and empties the column. Otherwise
 * (users elsewhere, not migrated yet, or SQL Server) the type comes from the
 * user model and there is no foreign key.
 */
final class UserColumn
{
    public static function add(Blueprint $table, string $column): void
    {
        $class = config('auth.providers.users.model');
        $user = is_string($class) && class_exists($class) && is_subclass_of($class, Model::class) ? new $class : null;
        $users = $user?->getTable() ?? 'users';
        $key = $user?->getKeyName() ?? 'id';
        $connection = Schema::getConnection();
        $here = ($user?->getConnectionName() ?? config('database.default')) === $connection->getName() && Schema::hasTable($users);
        $keyColumn = $here ? collect(Schema::getColumns($users))->firstWhere('name', $key) : null;

        $definition = ($keyColumn ? self::like($table, $column, $keyColumn) : null) ?? self::fromModel($table, $column, $user);
        $definition->nullable();

        // SQL Server refuses several SET NULL paths to one table, and NO ACTION would stop the app deleting users
        if ($keyColumn === null || $connection->getDriverName() === 'sqlsrv') {
            $table->index($column);

            return;
        }

        $table->foreign($column)->references($key)->on($users)->nullOnDelete();
    }

    /** A column of the same type as the users key, read from the database. */
    private static function like(Blueprint $table, string $column, array $key): ?ColumnDefinition
    {
        $type = strtolower((string) $key['type']);
        $name = strtolower((string) $key['type_name']);
        $unsigned = str_contains($type, 'unsigned');

        return match (true) {
            $name === 'uuid' => $table->uuid($column),
            (bool) preg_match('/^(?:character|char)\((\d+)\)/', $type, $m) => $table->char($column, (int) $m[1]),
            (bool) preg_match('/^(?:character varying|varchar)\((\d+)\)/', $type, $m) => $table->string($column, (int) $m[1]),
            in_array($name, ['int8', 'bigint'], true) => $table->bigInteger($column, unsigned: $unsigned),
            in_array($name, ['int4', 'int', 'integer'], true) => Schema::getConnection()->getDriverName() === 'sqlite'
                ? $table->unsignedBigInteger($column)
                : $table->integer($column, unsigned: $unsigned),
            in_array($name, ['int2', 'smallint'], true) => $table->smallInteger($column, unsigned: $unsigned),
            $name === 'mediumint' => $table->mediumInteger($column, unsigned: $unsigned),
            $name === 'varchar' => $table->string($column),
            default => null,
        };
    }

    /** The column type the user model implies: integer, UUID, ULID or text. */
    private static function fromModel(Blueprint $table, string $column, ?Model $user): ColumnDefinition
    {
        if ($user === null || in_array($user->getKeyType(), ['int', 'integer'], true)) {
            return $table->unsignedBigInteger($column);
        }

        $traits = class_uses_recursive($user);

        return match (true) {
            isset($traits[HasUlids::class]) => $table->ulid($column),
            isset($traits[HasUuids::class]) => $table->uuid($column),
            default => $table->string($column, 191),
        };
    }
}

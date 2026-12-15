<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * The guide's permissions in the app's permission system (spatie/laravel-permission).
 *
 * When the app groups permissions in a modules table (permissions.module_id), the
 * guide gets its own module, so the app's Roles screen shows them together.
 * Before the permission tables exist nothing is created.
 */
class Permissions
{
    public const READ = 'view_guide';

    public const ALL = ['view_guide', 'create_guide', 'update_guide', 'delete_guide', 'change_guide_status'];

    public const EDIT = ['create_guide', 'update_guide', 'delete_guide', 'change_guide_status'];

    public function available(): bool
    {
        return class_exists(Permission::class)
            && Schema::hasTable($this->table('permissions'));
    }

    public function sync(): void
    {
        if (! $this->available()) {
            return;
        }

        $moduleId = $this->moduleId();
        $guard = config('guide.access.guard', 'web');
        $permission = $this->permissionModel();

        foreach (self::ALL as $name) {
            $model = $permission::findOrCreate($name, $guard);

            if ($moduleId !== null && (int) $model->module_id !== $moduleId) {
                DB::table($this->table('permissions'))->where('id', $model->id)->update(['module_id' => $moduleId]);
            }
        }

        $this->forgetCache();
    }

    /**
     * True when all guide permissions exist (used by the health check).
     */
    public function present(): bool
    {
        return $this->available()
            && DB::table($this->table('permissions'))->whereIn('name', self::ALL)->count() === count(self::ALL);
    }

    public function grantReadingToAllRoles(): void
    {
        if (! $this->available()) {
            return;
        }

        $role = $this->roleModel();
        $role::query()->where('guard_name', config('guide.access.guard', 'web'))->each(fn ($r) => $r->givePermissionTo(self::READ));
        $this->forgetCache();
    }

    public function remove(): void
    {
        if (! $this->available()) {
            return;
        }

        $this->permissionModel()::query()->whereIn('name', self::ALL)->get()->each->delete();

        if ($this->hasModules()) {
            DB::table($this->modulesTable())->where('slug', $this->moduleSlug())->delete();
        }

        $this->forgetCache();
    }

    /**
     * Permissions grouped like the app's Roles screen, for "Who can see this".
     *
     * @return array<int,array{module:string,permissions:array<int,array{name:string,label:string}>}>
     */
    public function catalog(): array
    {
        if (! $this->available()) {
            return [];
        }

        $label = fn (string $name) => Str::ucfirst(str_replace('_', ' ', $name));
        $permissions = DB::table($this->table('permissions'))->orderBy('id')->get();

        if (! $this->hasModules()) {
            return [['module' => 'Permissions', 'permissions' => $permissions->map(fn ($p) => ['name' => $p->name, 'label' => $label($p->name)])->all()]];
        }

        $modules = DB::table($this->modulesTable())->orderBy('id')->pluck('name', 'id');

        return $permissions->groupBy('module_id')
            ->sortBy(fn ($group, $moduleId) => $modules->keys()->search($moduleId) === false ? PHP_INT_MAX : $modules->keys()->search($moduleId))
            ->map(fn ($group, $moduleId) => [
                'module' => $modules[$moduleId] ?? 'Other',
                'permissions' => $group->map(fn ($p) => ['name' => $p->name, 'label' => $label($p->name)])->values()->all(),
            ])
            ->values()
            ->all();
    }

    public function hasModules(): bool
    {
        return Schema::hasTable($this->modulesTable())
            && Schema::hasColumn($this->table('permissions'), 'module_id')
            && Schema::hasColumn($this->modulesTable(), 'slug');
    }

    public function moduleSlug(): string
    {
        return (string) config('guide.access.module.slug', 'guide_management');
    }

    private function moduleId(): ?int
    {
        if (! $this->hasModules()) {
            return null;
        }

        $table = $this->modulesTable();
        $existing = DB::table($table)->where('slug', $this->moduleSlug())->value('id');

        if ($existing !== null) {
            return (int) $existing;
        }

        $row = ['name' => config('guide.access.module.name', 'Guide Management'), 'slug' => $this->moduleSlug()];

        foreach (['created_at', 'updated_at'] as $column) {
            if (Schema::hasColumn($table, $column)) {
                $row[$column] = now();
            }
        }

        return (int) DB::table($table)->insertGetId($row);
    }

    private function modulesTable(): string
    {
        return (string) config('guide.access.module.table', 'modules');
    }

    private function table(string $name): string
    {
        return (string) config("permission.table_names.{$name}", $name);
    }

    /** @return class-string */
    private function permissionModel(): string
    {
        return config('permission.models.permission', Permission::class);
    }

    /** @return class-string */
    private function roleModel(): string
    {
        return config('permission.models.role', Role::class);
    }

    private function forgetCache(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}

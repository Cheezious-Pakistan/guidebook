<?php

namespace Cheezious\Guide\Support;

use Illuminate\Database\Eloquent\Relations\Relation;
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

    /** Names of the roles that may read the guide. @return array<int,string> */
    public function readerRoles(): array
    {
        return $this->available() ? array_values(array_unique(array_merge(...array_values($this->grants([self::READ])['roles'] ?: [[]])))) : [];
    }

    /**
     * Who holds each guide permission, by role name and by model, so the grants
     * can be put back after a seeder deletes the permissions (see PermissionGuard).
     *
     * @return array{existed:bool,roles:array<string,array<int,string>>,models:array<string,array<int,array{0:string,1:mixed}>>}
     */
    public function snapshot(): array
    {
        if (! $this->available()) {
            return ['existed' => false, 'roles' => [], 'models' => []];
        }

        return ['existed' => $this->present()] + $this->grants(self::ALL);
    }

    /** Creates missing guide permissions and gives them back to whoever held them in $snapshot. */
    public function restore(array $snapshot): void
    {
        if (! $this->available()) {
            return;
        }

        $this->sync();
        $ids = DB::table($this->table('permissions'))->whereIn('name', self::ALL)->pluck('id', 'name');
        [$rolePivot, $permissionPivot, $modelKey] = $this->pivotKeys();
        $roleIds = DB::table($this->table('roles'))->pluck('id', 'name');

        foreach ($snapshot['roles'] ?? [] as $permission => $roles) {
            foreach ($roles as $role) {
                if (isset($ids[$permission], $roleIds[$role])) {
                    DB::table($this->table('role_has_permissions'))->insertOrIgnore([$rolePivot => $roleIds[$role], $permissionPivot => $ids[$permission]]);
                }
            }
        }

        foreach ($snapshot['models'] ?? [] as $permission => $models) {
            foreach ($models as [$type, $id]) {
                $class = Relation::getMorphedModel($type) ?? $type;

                if (isset($ids[$permission]) && class_exists($class) && $class::query()->whereKey($id)->exists()) {
                    DB::table($this->table('model_has_permissions'))->insertOrIgnore([$permissionPivot => $ids[$permission], 'model_type' => $type, $modelKey => $id]);
                }
            }
        }

        if (! ($snapshot['existed'] ?? true) && config('guide.access.readers_on_install', 'all_roles') === 'all_roles') {
            $this->grantReadingToAllRoles();
        }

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

    /**
     * @param  array<int,string>  $names
     * @return array{roles:array<string,array<int,string>>,models:array<string,array<int,array{0:string,1:mixed}>>}
     */
    private function grants(array $names): array
    {
        [$rolePivot, $permissionPivot, $modelKey] = $this->pivotKeys();
        $ids = DB::table($this->table('permissions'))->whereIn('name', $names)->pluck('name', 'id');
        $roles = DB::table($this->table('role_has_permissions').' as rp')
            ->join($this->table('roles').' as r', 'r.id', '=', 'rp.'.$rolePivot)
            ->whereIn('rp.'.$permissionPivot, $ids->keys())
            ->get(['r.name', 'rp.'.$permissionPivot.' as permission']);
        $models = DB::table($this->table('model_has_permissions'))
            ->whereIn($permissionPivot, $ids->keys())
            ->get([$permissionPivot.' as permission', 'model_type', $modelKey.' as model']);
        $out = ['roles' => [], 'models' => []];

        foreach ($roles as $row) {
            $out['roles'][$ids[$row->permission]][] = $row->name;
        }

        foreach ($models as $row) {
            $out['models'][$ids[$row->permission]][] = [$row->model_type, $row->model];
        }

        return $out;
    }

    /** @return array{0:string,1:string,2:string} role pivot key, permission pivot key, model key */
    private function pivotKeys(): array
    {
        return [
            (string) (config('permission.column_names.role_pivot_key') ?: 'role_id'),
            (string) (config('permission.column_names.permission_pivot_key') ?: 'permission_id'),
            (string) (config('permission.column_names.model_morph_key') ?: 'model_id'),
        ];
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

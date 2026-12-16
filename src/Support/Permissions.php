<?php

namespace Cheezious\Guide\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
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
            && Installed::has($this->table('permissions'))
            && Installed::has($this->table('roles'));
    }

    public function sync(): void
    {
        if (! $this->available()) {
            return;
        }

        // spatie's copy of the permissions can predate a migrate:fresh
        $this->forgetCache();
        $moduleId = $this->moduleId();
        $guard = config('guide.access.guard', 'web');
        $permission = $this->permissionModel();

        $existing = $permission::query()->whereIn('name', self::ALL)->where('guard_name', $guard)->get()->keyBy('name');

        foreach (self::ALL as $name) {
            // Created with any required columns the app added to permissions filled in
            $model = $existing[$name] ?? $permission::create(Columns::complete($this->table('permissions'), array_filter(['name' => $name, 'guard_name' => $guard, 'module_id' => $moduleId], fn ($value) => $value !== null)));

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

    /**
     * Gives reading to the roles the install policy names (access.readers_on_install:
     * 'all_roles', 'none' or a list of role names). Admins can always read.
     */
    public function grantReadingToAllRoles(): void
    {
        if (! $this->available()) {
            return;
        }

        $this->roleModel()::query()
            ->where('guard_name', config('guide.access.guard', 'web'))
            ->each(fn ($role) => $this->grantReadingTo($role));
        $this->forgetCache();
    }

    /**
     * Reading for roles created since $names was taken (by a seeder, after the guide's
     * migration already ran), under the install policy.
     *
     * @param  array<int,string>  $names
     */
    public function grantReadingToRolesOtherThan(array $names): void
    {
        if (! $this->available()) {
            return;
        }

        $this->roleModel()::query()
            ->where('guard_name', config('guide.access.guard', 'web'))
            ->whereNotIn('name', $names)
            ->each(fn ($role) => $this->grantReadingTo($role));
        $this->forgetCache();
    }

    /** @return array<int,string> */
    public function roleNames(): array
    {
        return $this->available() ? DB::table($this->table('roles'))->pluck('name')->all() : [];
    }

    /** Gives reading to one role when the install policy covers it (a role just created, for example). */
    public function grantReadingTo(Model $role): bool
    {
        $policy = config('guide.access.readers_on_install', 'all_roles');
        $covered = $policy === 'all_roles' || (is_array($policy) && in_array($role->getAttribute('name'), $policy, true));

        if (! $covered
            || $role->getAttribute('guard_name') !== config('guide.access.guard', 'web')
            || ! DB::table($this->table('permissions'))->where('name', self::READ)->where('guard_name', $role->getAttribute('guard_name'))->exists()) {
            return false;
        }

        $role->givePermissionTo(self::READ);

        return true;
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

        if (! ($snapshot['existed'] ?? true)) {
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

        $rows = DB::table($this->modulesTable())->orderBy('id')->get();
        $names = $rows->pluck('name', 'id');
        // "Parent › Child" where the app keeps modules in a tree
        $modules = $rows->mapWithKeys(fn ($m) => [$m->id => isset($m->parent_id, $names[$m->parent_id]) ? $names[$m->parent_id].' › '.$m->name : $m->name]);

        // In a tree, children of one parent sit together; otherwise the app's own order
        $order = ($rows->contains(fn ($m) => isset($m->parent_id)) ? $modules->sort(SORT_NATURAL | SORT_FLAG_CASE) : $modules)->keys()->flip();

        return $permissions->groupBy('module_id')
            ->sortBy(fn ($group, $moduleId) => $order[$moduleId] ?? PHP_INT_MAX)
            ->map(fn ($group, $moduleId) => [
                'module' => $modules[$moduleId] ?? 'Other',
                'permissions' => $group->map(fn ($p) => ['name' => $p->name, 'label' => $label($p->name)])->values()->all(),
            ])
            ->values()
            ->all();
    }

    public function hasModules(): bool
    {
        return Installed::has($this->modulesTable())
            && Installed::column($this->table('permissions'), 'module_id')
            && Installed::column($this->modulesTable(), 'slug');
    }

    public function moduleSlug(): string
    {
        return (string) config('guide.access.module.slug', 'guide_management');
    }

    /**
     * The module the guide permissions belong to, created when missing. Where the app
     * keeps modules in a tree (a parent_id column, permissions on the child modules),
     * the guide's module goes under a parent too, so the app's Roles screen shows it.
     */
    private function moduleId(): ?int
    {
        if (! $this->hasModules()) {
            return null;
        }

        $table = $this->modulesTable();
        $parent = $this->parentModuleId();
        $existing = DB::table($table)->where('slug', $this->moduleSlug())->first();

        if ($existing !== null) {
            if ($parent !== null && property_exists($existing, 'parent_id') && (int) $existing->parent_id !== $parent) {
                DB::table($table)->where('id', $existing->id)->update(['parent_id' => $parent]);
            }

            return (int) $existing->id;
        }

        return $this->createModule(
            (string) config('guide.access.module.name', 'Guide Management'),
            $this->moduleSlug(),
            $parent,
            'Who can read and write the user guide.',
        );
    }

    /** The parent module (access.module.parent: 'auto', a module slug, or null for none). */
    private function parentModuleId(): ?int
    {
        $table = $this->modulesTable();
        $setting = config('guide.access.module.parent', 'auto');

        if ($setting === null || $setting === false || $setting === '' || ! Installed::column($table, 'parent_id')) {
            return null;
        }

        if ($setting === 'auto') {
            // Does the app hang permissions on child modules?
            $nested = DB::table($this->table('permissions').' as p')
                ->join($table.' as m', 'm.id', '=', 'p.module_id')
                ->whereNotNull('m.parent_id')
                ->exists();

            if (! $nested) {
                return null;
            }

            $setting = 'guide';
        }

        $id = DB::table($table)->where('slug', (string) $setting)->value('id');

        return $id !== null ? (int) $id : $this->createModule(Str::headline((string) $setting), (string) $setting, null, 'The user guide.');
    }

    /** Inserts a module, filling the columns this app's modules table has. */
    private function createModule(string $name, string $slug, ?int $parent, string $description): int
    {
        $table = $this->modulesTable();
        $has = fn (string $column) => Installed::column($table, $column);

        // modules.name is often unique: an app module already called that keeps its name
        if (DB::table($table)->where('name', $name)->where('slug', '!=', $slug)->exists()) {
            $name .= ' ('.$slug.')';
        }

        $row = ['name' => $name, 'slug' => $slug];
        $optional = [
            'parent_id' => $parent,
            'description' => $description,
            'icon' => 'bi-book',
            'is_enabled' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        foreach ($optional as $column => $value) {
            if ($has($column) && ($column !== 'parent_id' || $parent !== null)) {
                $row[$column] = $value;
            }
        }

        if ($has('sort_order')) {
            $row['sort_order'] = (int) DB::table($table)->when($has('parent_id'), fn ($q) => $parent === null ? $q->whereNull('parent_id') : $q->where('parent_id', $parent))->max('sort_order') + 1;
        }

        return (int) DB::table($table)->insertGetId(Columns::complete($table, $row));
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

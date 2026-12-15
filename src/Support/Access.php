<?php

namespace Cheezious\Guide\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Who may do what in the guide.
 *
 * Admins (the app's own rule, found automatically) may do everything; everyone
 * else needs the guide permissions. "auto" uses, in order: a User::isAdmin()
 * method, roles with an is_admin column, then the role names in config.
 */
class Access
{
    private ?bool $rolesHaveAdminFlag = null;

    public function isAdmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        $rule = config('guide.access.admin', 'auto');

        if (is_callable($rule)) {
            return (bool) $rule($user);
        }

        if ($rule === 'auto' && method_exists($user, 'isAdmin')) {
            return (bool) $user->isAdmin();
        }

        if (! method_exists($user, 'getRoleNames')) {
            return false;
        }

        if ($this->rolesHaveAdminFlag() && $user->roles->contains(fn ($role) => (bool) $role->is_admin)) {
            return true;
        }

        return $user->getRoleNames()->intersect((array) config('guide.access.admin_roles', ['Super Admin']))->isNotEmpty();
    }

    /** The admin rule in use, in plain words. */
    public function describe(): string
    {
        $rule = config('guide.access.admin', 'auto');
        $model = config('auth.providers.users.model');
        $names = implode(', ', (array) config('guide.access.admin_roles', ['Super Admin']));

        return match (true) {
            is_callable($rule) => 'a rule set in config/guide.php',
            $rule === 'auto' && is_string($model) && method_exists($model, 'isAdmin') => "the app's own check (".class_basename($model).'::isAdmin())',
            $this->rolesHaveAdminFlag() => "roles marked as admin (is_admin), or named {$names}",
            default => "roles named {$names}",
        };
    }

    public function roleIsAdmin(Model $role): bool
    {
        return ($this->rolesHaveAdminFlag() && (bool) $role->is_admin)
            || in_array($role->name, (array) config('guide.access.admin_roles', ['Super Admin']), true);
    }

    public function allows(?Authenticatable $user, string ...$permissions): bool
    {
        if ($user === null) {
            return false;
        }

        if ($this->isAdmin($user)) {
            return true;
        }

        foreach ($permissions as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Stops the request unless the user holds any of the permissions.
     */
    public function authorize(string ...$permissions): void
    {
        abort_unless($this->allows(auth()->user(), ...$permissions), 403, 'Unauthorized action.');
    }

    /**
     * Only admins change the package settings.
     */
    public function authorizeAdmin(): void
    {
        abort_unless($this->isAdmin(auth()->user()), 403, 'Unauthorized action.');
    }

    private function rolesHaveAdminFlag(): bool
    {
        return $this->rolesHaveAdminFlag ??= Schema::hasTable(config('permission.table_names.roles', 'roles'))
            && Schema::hasColumn(config('permission.table_names.roles', 'roles'), 'is_admin');
    }
}

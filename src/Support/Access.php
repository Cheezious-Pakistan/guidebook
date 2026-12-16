<?php

namespace Cheezious\Guide\Support;

use Cheezious\Guide\Models\GuidePage;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Throwable;
use WeakMap;

/**
 * Who may do what in the guide.
 *
 * Admins may do everything. Who counts as an admin (access.admin):
 * - 'auto': User::isAdmin() when the app has it, else roles with an is_admin
 *   column set, else the role names in access.admin_roles;
 * - 'method': User::isAdmin() only;
 * - 'flag:<column>': roles with that column set, for example 'flag:is_system';
 * - 'roles': the role names in access.admin_roles only;
 * - 'App\Support\Admins@check' (or ::check): the app's own rule, given the user.
 *   A string, unlike a closure, survives config:cache.
 *
 * Everyone else needs the guide permissions. Reading (access.readers) can
 * instead be open to every logged-in user ('members'). access.check, a string
 * like the admin rule, can add the app's own condition (a module switched off,
 * for example): it is given the user and the permission and may return false.
 */
class Access
{
    /** Per request: user => admin or not (a request ends, its answers go). */
    private ?WeakMap $answers = null;

    /** Per request: is any page published? */
    private ?WeakMap $published = null;

    public function isAdmin(?Authenticatable $user): bool
    {
        if ($user === null) {
            return false;
        }

        $request = app()->bound('request') ? app('request') : null;
        $this->answers ??= new WeakMap;

        if ($request !== null && isset($this->answers[$request]) && isset($this->answers[$request][$user])) {
            return $this->answers[$request][$user];
        }

        $answer = $this->decideAdmin($user);

        if ($request !== null) {
            $this->answers[$request] ??= new WeakMap;
            $this->answers[$request][$user] = $answer;
        }

        return $answer;
    }

    /** Can a guest be sent to a log in page: a route named login, or the app's redirectGuestsTo? */
    public static function guestsCanLogIn(Request $request): bool
    {
        if (Route::has('login')) {
            return true;
        }

        // Laravel's default redirectGuestsTo is route('login') itself, which fails here
        try {
            return (new AuthenticationException)->redirectTo($request) !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /** A person's name in messages and history, whatever the users table calls it. */
    public static function nameOf(?Authenticatable $user): string
    {
        // data_get: safe on users that are not Eloquent models
        $get = fn (string $key) => trim((string) data_get($user, $key));
        $full = trim($get('first_name').' '.$get('last_name'));

        return $get('name') ?: $get('full_name') ?: $full ?: $get('username') ?: $get('email') ?: 'Someone';
    }

    public function roleIsAdmin(Model $role): bool
    {
        $rule = config('guide.access.admin', 'auto');
        $names = (array) config('guide.access.admin_roles', ['Super Admin']);

        if (is_string($rule) && str_starts_with($rule, 'flag:')) {
            $column = substr($rule, 5);

            return $this->roleColumn($column) && (bool) $role->getAttribute($column);
        }

        if ($rule === 'roles') {
            return in_array($role->name, $names, true);
        }

        return ($this->roleColumn('is_admin') && (bool) $role->getAttribute('is_admin'))
            || in_array($role->name, $names, true);
    }

    /**
     * @guidecan: allows(), except that people who can only read see the guide's menu
     * item once there is something to read. Asked once per request.
     */
    public function allowsInMenu(?Authenticatable $user, string ...$permissions): bool
    {
        if (! $this->allows($user, ...$permissions)) {
            return false;
        }

        if ($permissions !== [Permissions::READ] || $this->allows($user, ...Permissions::EDIT)) {
            return true;
        }

        $request = app()->bound('request') ? app('request') : null;
        $this->published ??= new WeakMap;

        if ($request === null || ! isset($this->published[$request])) {
            // Rendered in the app's own menu: a guide problem hides the item, never the page
            try {
                $found = Installed::guide() && Installed::isolated(fn () => GuidePage::query()->published()->whereHas('chapter', fn ($chapter) => $chapter->active())->exists());
            } catch (Throwable $e) {
                report($e);
                $found = false;
            }

            if ($request === null) {
                return $found;
            }

            $this->published[$request] = $found;
        }

        return $this->published[$request];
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
            $has = $permission === Permissions::READ && config('guide.access.readers', 'permission') === 'members'
                ? true
                : $user->can($permission);

            if ($has && $this->appAllows($user, $permission)) {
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

    /** The admin rule in use, in plain words. */
    public function describe(): string
    {
        $rule = config('guide.access.admin', 'auto');
        $model = config('auth.providers.users.model');
        $names = implode(', ', (array) config('guide.access.admin_roles', ['Super Admin']));

        return match (true) {
            $rule instanceof \Closure => 'a rule set in config/guide.php (a closure: it stops config:cache from working; use a "Class@method" string)',
            is_string($rule) && (str_contains($rule, '@') || str_contains($rule, '::')) => "the app's own rule ({$rule})",
            is_string($rule) && str_starts_with($rule, 'flag:') => 'roles with '.substr($rule, 5).' set',
            $rule === 'roles' => "roles named {$names}",
            $rule === 'method' => "the app's own check (".(is_string($model) ? class_basename($model) : 'User').'::isAdmin())',
            is_string($model) && method_exists($model, 'isAdmin') => "the app's own check (".class_basename($model).'::isAdmin())',
            $this->roleColumn('is_admin') => "roles marked as admin (is_admin), or named {$names}",
            default => "roles named {$names}",
        };
    }

    /** "Class@method" or "Class::method" from config, as a callable (closures pass through). */
    public static function callable(mixed $rule): ?callable
    {
        if ($rule instanceof \Closure) {
            return $rule;
        }

        // [Class::class, 'method'] (as 0.3 configs may have) means the same as "Class@method"
        if (is_array($rule) && array_is_list($rule) && count($rule) === 2 && is_string($rule[1])) {
            if (! is_string($rule[0])) {
                return is_callable($rule) ? $rule : null;
            }

            $rule = $rule[0].'@'.$rule[1];
        }

        if (! is_string($rule) || ! preg_match('/^([\\\\\w]+)(?:@|::)(\w+)$/', $rule, $m)) {
            return null;
        }

        if (! class_exists($m[1]) || ! method_exists($m[1], $m[2])) {
            throw new InvalidArgumentException("The guide access rule {$rule} names a class or method that does not exist.");
        }

        return (new \ReflectionMethod($m[1], $m[2]))->isStatic() ? [$m[1], $m[2]] : [app($m[1]), $m[2]];
    }

    private function decideAdmin(Authenticatable $user): bool
    {
        $rule = config('guide.access.admin', 'auto');

        if (($callable = self::callable($rule)) !== null) {
            return (bool) $callable($user);
        }

        if ($rule === 'method' || ($rule === 'auto' && method_exists($user, 'isAdmin'))) {
            return method_exists($user, 'isAdmin') && (bool) $user->isAdmin();
        }

        if (! method_exists($user, 'getRoleNames')) {
            return false;
        }

        if (is_string($rule) && str_starts_with($rule, 'flag:')) {
            $column = substr($rule, 5);

            return $this->roleColumn($column) && $user->roles->contains(fn ($role) => (bool) $role->getAttribute($column));
        }

        if ($rule !== 'roles' && $this->roleColumn('is_admin') && $user->roles->contains(fn ($role) => (bool) $role->is_admin)) {
            return true;
        }

        return $user->getRoleNames()->intersect((array) config('guide.access.admin_roles', ['Super Admin']))->isNotEmpty();
    }

    /** The app's extra condition (access.check); anything but false lets the permission stand. */
    private function appAllows(Authenticatable $user, string $permission): bool
    {
        $check = self::callable(config('guide.access.check'));

        try {
            return $check === null || $check($user, $permission) !== false;
        } catch (Throwable $e) {
            report($e);

            return false;
        }
    }

    private function roleColumn(string $column): bool
    {
        return Installed::column((string) config('permission.table_names.roles', 'roles'), $column);
    }
}

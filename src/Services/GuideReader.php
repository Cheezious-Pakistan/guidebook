<?php

namespace Cheezious\Guide\Services;

use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\Permissions;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Who is reading the guide: a visitor who is not logged in, an admin, or
 * someone with roles and permissions. Built from the request's user, or from
 * a role (or a visitor) for "Preview as".
 *
 * Content lists who it is meant for in visible_to: permission names,
 * "role:<id>" for a role, and "@members" for anyone who is logged in. Any one
 * match is enough; an empty list means everyone who can read the page.
 */
final class GuideReader
{
    public const MEMBERS = '@members';

    public const ROLE_PREFIX = 'role:';

    /**
     * @param  array<int,string>  $permissions
     * @param  array<int,int>  $roleIds
     */
    private function __construct(
        public readonly bool $isAdmin,
        public readonly bool $isGuest,
        public readonly bool $canOpenGuide,
        private readonly array $permissions,
        private readonly array $roleIds,
    ) {}

    public static function forUser(?Authenticatable $user): self
    {
        if ($user === null) {
            return self::guest();
        }

        $permissions = method_exists($user, 'getAllPermissions') ? $user->getAllPermissions()->pluck('name')->all() : [];
        $roleIds = method_exists($user, 'roles') ? $user->roles->pluck('id')->all() : [];
        $access = app(Access::class);

        return new self($access->isAdmin($user), false, $access->allows($user, Permissions::READ), $permissions, $roleIds);
    }

    public static function forRole(Model $role): self
    {
        $permissions = $role->permissions()->pluck('name')->all();
        $isAdmin = app(Access::class)->roleIsAdmin($role);
        $reads = $isAdmin || config('guide.access.readers', 'permission') === 'members' || in_array(Permissions::READ, $permissions, true);

        return new self($isAdmin, false, $reads, $permissions, [$role->id]);
    }

    public static function guest(): self
    {
        return new self(false, true, false, [], []);
    }

    /**
     * Public pages are for everyone (while public pages are turned on); other
     * pages need the guide permission and must be meant for this reader.
     */
    public function canSeePage(bool $isPublic, mixed $visibleTo): bool
    {
        return ($isPublic && self::publicPagesOn()) || ($this->canOpenGuide && $this->canSee($visibleTo));
    }

    public static function publicPagesOn(): bool
    {
        return (bool) config('guide.public.enabled', true);
    }

    /**
     * A part of a page (or a page, once the guide may be opened).
     */
    public function canSee(mixed $visibleTo): bool
    {
        if (! is_array($visibleTo) || $visibleTo === []) {
            return true;
        }

        if ($this->isGuest) {
            return false;
        }

        if ($this->isAdmin) {
            return true;
        }

        foreach ($visibleTo as $token) {
            if (! is_string($token)) {
                continue;
            }

            if ($token === self::MEMBERS || in_array($token, $this->permissions, true)) {
                return true;
            }

            if (str_starts_with($token, self::ROLE_PREFIX) && in_array((int) substr($token, strlen(self::ROLE_PREFIX)), $this->roleIds, true)) {
                return true;
            }
        }

        return false;
    }
}

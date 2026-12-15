<?php

namespace Cheezious\Guide\Http\Controllers\Concerns;

use Cheezious\Guide\Support\Access;

trait AuthorizesGuide
{
    protected function authorizePermission(string $permission): void
    {
        app(Access::class)->authorize($permission);
    }

    protected function authorizeAnyPermission(array $permissions): void
    {
        app(Access::class)->authorize(...$permissions);
    }
}

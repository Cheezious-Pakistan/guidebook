<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writing screens answer only people who may write something, before any input
 * is checked: a reader must not learn which chapters or pages exist from the
 * validation messages. Each action still checks its own permission.
 */
final class EnsureGuideWriter
{
    public function __construct(private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->access->allows($request->user(), ...Permissions::EDIT), 403, 'Unauthorized action.');

        return $next($request);
    }
}

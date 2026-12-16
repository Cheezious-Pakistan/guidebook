<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lays the values saved on the Settings screen over config/guide.php for the guide's own screens.
 */
class ApplyGuideSettings
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->settings->apply();

        // Staff who sign in on another guard (access.guard, "admin" say) are readers, not visitors
        $guard = (string) config('guide.access.guard', 'web');

        if ($guard !== Auth::getDefaultDriver() && config("auth.guards.{$guard}") !== null) {
            Auth::shouldUse($guard);
        }

        return $next($request);
    }
}

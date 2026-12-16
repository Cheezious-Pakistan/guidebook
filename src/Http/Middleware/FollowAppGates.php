<?php

namespace Cheezious\Guide\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\AuthenticateWithBasicAuth;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Middleware\ThrottleRequestsWithRedis;
use Illuminate\Routing\Middleware\ValidateSignature;
use Illuminate\Routing\MiddlewareNameResolver;
use Illuminate\Routing\Route;
use Illuminate\Routing\Router;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;
use WeakMap;

/**
 * Logged-in readers and writers pass the same checks the app puts on its own
 * screens ("change your password first", "verify your email"), so the guide is
 * no way around them.
 *
 * guide.app_gates "auto" copies what the app's home route (guide.app_home,
 * "dashboard") runs on top of the guide's own middleware. A list of middleware
 * names sets them instead; [] turns this off. Signing in, permissions and rate
 * limits are never copied: the guide decides who may read, and visitors on
 * public pages are not asked.
 */
final class FollowAppGates
{
    private const NEVER = [
        Authenticate::class, AuthenticateWithBasicAuth::class, Authorize::class, RequirePassword::class,
        ThrottleRequests::class, ThrottleRequestsWithRedis::class, ValidateSignature::class,
        'Spatie\Permission\Middleware\PermissionMiddleware', 'Spatie\Permission\Middleware\RoleMiddleware',
        'Spatie\Permission\Middleware\RoleOrPermissionMiddleware',
        'Spatie\Permission\Middlewares\PermissionMiddleware', 'Spatie\Permission\Middlewares\RoleMiddleware',
        'Spatie\Permission\Middlewares\RoleOrPermissionMiddleware',
    ];

    /** @var WeakMap<Router,array<string,array<int,string>>>|null per app: guide route => gates */
    private static ?WeakMap $gates = null;

    public function __construct(private readonly Router $router) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();

        if ($request->user() === null || ! $route instanceof Route) {
            return $next($request);
        }

        self::$gates ??= new WeakMap;
        $known = self::$gates[$this->router] ?? [];
        $gates = $known[$route->getName() ?? $route->uri()] ??= $this->gatesFor($route);
        self::$gates[$this->router] = $known;

        return $gates === []
            ? $next($request)
            : (new Pipeline(app()))->send($request)->through($gates)->then($next);
    }

    /**
     * The app's middleware the guide route runs too, resolved to classes.
     *
     * @return array<int,string>
     */
    public function gatesFor(Route $guide): array
    {
        $setting = config('guide.app_gates', 'auto');

        try {
            if (is_array($setting)) {
                $gates = collect($setting)
                    ->flatMap(fn ($name) => (array) MiddlewareNameResolver::resolve($name, $this->router->getMiddleware(), $this->router->getMiddlewareGroups()))
                    ->all();
            } elseif ($setting === 'auto' && ($home = $this->router->getRoutes()->getByName((string) config('guide.app_home', 'dashboard'))) !== null) {
                $gates = $this->router->gatherRouteMiddleware($home);
            } else {
                return [];
            }

            $own = $this->router->gatherRouteMiddleware($guide);
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        // Compared by class, so "throttle:60,1" and "throttle:guide" count as the same
        $class = fn ($middleware) => is_string($middleware) ? Str::before($middleware, ':') : null;
        $skip = [...self::NEVER, ...array_filter(array_map($class, $own))];

        return array_values(array_filter(array_unique(array_filter($gates, 'is_string')), fn ($gate) => ! in_array($class($gate), $skip, true)));
    }

    public static function forget(): void
    {
        self::$gates = null;
    }
}

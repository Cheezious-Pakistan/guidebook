<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An app with no log in page (no route named login, no redirectGuestsTo) makes
 * Laravel fail while sending a guest there. On the guide's writing screens such
 * a guest gets a plain "log in to use the guide" instead. Runs before the app's
 * auth middleware (see the middleware priority in the service provider).
 */
final class AnswerGuestsWithoutLogIn
{
    public function handle(Request $request, Closure $next): Response
    {
        $guard = (string) config('guide.access.guard', 'web');
        $guest = (config("auth.guards.{$guard}") !== null ? Auth::guard($guard) : Auth::guard())->guest();

        abort_if($guest && ! $request->expectsJson() && ! Access::guestsCanLogIn($request), 403, 'Log in to use the guide.');

        return $next($request);
    }
}

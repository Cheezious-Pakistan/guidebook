<?php

namespace Cheezious\Guide\Tests\Fixtures;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Like the apps' own gate: someone who must change their password goes to their profile first. */
class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() && str_starts_with((string) $request->user()->name, 'Must change')) {
            return redirect('/profile');
        }

        return $next($request);
    }
}

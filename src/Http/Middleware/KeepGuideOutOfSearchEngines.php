<?php

namespace Cheezious\Guide\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guide pages and pictures, public ones included, stay out of search engines
 * unless config guide.public.noindex is turned off.
 */
class KeepGuideOutOfSearchEngines
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (config('guide.public.noindex', true)) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}

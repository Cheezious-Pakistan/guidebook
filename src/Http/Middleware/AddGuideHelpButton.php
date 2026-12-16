<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\Installed;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\Settings;
use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Adds a Help button that opens the guide to the app's own screens, when it is
 * turned on in the settings. Only for people who can read the guide, only on
 * whole HTML pages behind the app's log in (never public pages, players or
 * kiosks), never on the guide's own screens or on routes listed in
 * help_button.except. It never breaks the page: on any error the page is sent
 * as the app made it.
 */
class AddGuideHelpButton
{
    public function __construct(private readonly Settings $settings, private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            if (Installed::isolated(fn () => $this->applies($request, $response))) {
                $html = (string) $response->getContent();
                $button = view('guide::partials.help-button', [
                    'text' => (string) config('guide.help_button.text', 'Help'),
                    'position' => config('guide.help_button.position') === 'bottom-left' ? 'bottom-left' : 'bottom-right',
                ])->render();

                $html = substr_replace($html, $button, (int) strripos($html, '</body>'), 0);
                $response->setContent(AddGuideLinkToLogin::withStyles($html, ['theme.css', 'app-pages.css']));
            }
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function applies(Request $request, Response $response): bool
    {
        // Cheap checks first: most requests stop here without touching the database
        if ($request->user() === null
            || $request->ajax()
            || $request->expectsJson()
            || $this->partialPage($request)
            || $request->routeIs('guide.*')
            || ! $this->behindLogin($request)
            || ! AddGuideLinkToLogin::isHtmlPage($request, $response)
            || ! Installed::has('guide_settings')) {
            return false;
        }

        $this->settings->apply();

        if (! config('guide.help_button.enabled', false)) {
            return false;
        }

        foreach ((array) config('guide.help_button.except', []) as $pattern) {
            if (is_string($pattern) && $pattern !== '' && ($request->routeIs($pattern) || $request->is(ltrim($pattern, '/')))) {
                return false;
            }
        }

        return $this->access->allows($request->user(), Permissions::READ);
    }

    /** A request for part of a page (Livewire, Inertia, Turbo, pjax, htmx), not a whole page. */
    private function partialPage(Request $request): bool
    {
        foreach (['X-Livewire', 'X-Inertia', 'Turbo-Frame', 'X-PJAX', 'HX-Request'] as $header) {
            if ($request->headers->has($header)) {
                return true;
            }
        }

        return false;
    }

    /** The route needs a logged-in user (auth middleware). */
    private function behindLogin(Request $request): bool
    {
        foreach ((array) $request->route()?->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && ($middleware === 'auth' || str_starts_with($middleware, 'auth:') || is_a($middleware, Authenticate::class, true))) {
                return true;
            }
        }

        return false;
    }
}

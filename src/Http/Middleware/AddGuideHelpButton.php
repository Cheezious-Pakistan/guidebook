<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\Permissions;
use Cheezious\Guide\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds a Help button to every screen of the app that opens the guide, when
 * turned on in the settings. Only for people who can read the guide, only on
 * whole HTML pages, and never on the guide's own screens.
 */
class AddGuideHelpButton
{
    public function __construct(private readonly Settings $settings, private readonly Access $access) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->applies($request, $response)) {
            return $response;
        }

        $html = (string) $response->getContent();
        $at = strripos($html, '</body>');
        $button = view('guide::partials.help-button', [
            'text' => (string) config('guide.help_button.text', 'Help'),
            'position' => config('guide.help_button.position') === 'bottom-left' ? 'bottom-left' : 'bottom-right',
        ])->render();

        $response->setContent(AddGuideLinkToLogin::withStyles(substr_replace($html, $button, (int) $at, 0), ['theme.css', 'app-pages.css']));

        return $response;
    }

    private function applies(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET')
            || $request->user() === null
            || $request->ajax()
            || $request->expectsJson()
            || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || ! is_string($content = $response->getContent())
            || stripos($content, '</body>') === false
            || $request->routeIs('guide.*')) {
            return false;
        }

        $this->settings->apply();

        return (bool) config('guide.help_button.enabled', false)
            && $this->access->allows($request->user(), Permissions::READ);
    }
}

<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Support\Assets;
use Cheezious\Guide\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds "Need help? Read the guide" to the log in screen, without changing the
 * app's views: under the log in form (copying the class of a link already in
 * it, such as "Forgot password?", so it looks like the rest of the screen), at
 * the top right of the page, or at the bottom. Shown only to visitors, and only
 * when at least one guide page is public.
 */
class AddGuideLinkToLogin
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->applies($request, $response)) {
            return $response;
        }

        $html = (string) $response->getContent();
        $action = preg_quote(route((string) config('guide.login_link.route', 'login'), [], false), '#');
        $hasForm = preg_match('#<form\b[^>]*action="(?:https?://[^"/]+)?'.$action.'"[^>]*>.*?</form>#is', $html, $form, PREG_OFFSET_CAPTURE);
        $position = (string) config('guide.login_link.position', 'form');
        $position = in_array($position, ['form', 'top', 'bottom'], true) ? $position : 'form';

        if ($position === 'form' && ! $hasForm) {
            $position = 'bottom';
        }

        preg_match('#<a\b[^>]*\bclass="([^"]+)"#i', $hasForm ? $form[0][0] : '', $link);
        $snippet = '<p class="g-login-link is-'.$position.'"><a href="'.e(route('guide.index')).'" class="'.e($link[1] ?? 'g-login-link-a').'">'
            .e((string) config('guide.login_link.text', 'Need help? Read the guide')).'</a></p>';

        $html = match ($position) {
            'form' => substr_replace($html, $snippet, $form[0][1] + strlen($form[0][0]), 0),
            'top' => (string) preg_replace('#<body\b[^>]*>#i', '$0'.$snippet, $html, 1),
            'bottom' => $this->beforeBodyEnd($html, $snippet),
        };

        $response->setContent(self::withStyles($html, ['app-pages.css']));

        return $response;
    }

    /** Adds the package's stylesheets to the page head (or the top of the page when it has none). */
    public static function withStyles(string $html, array $files): string
    {
        $links = implode('', array_map(fn ($file) => '<link rel="stylesheet" href="'.e(Assets::url($file)).'">', $files));

        return stripos($html, '</head>') !== false ? (string) preg_replace('#</head>#i', $links.'</head>', $html, 1) : $links.$html;
    }

    private function beforeBodyEnd(string $html, string $snippet): string
    {
        $at = strripos($html, '</body>');

        return $at === false ? $html.$snippet : substr_replace($html, $snippet, $at, 0);
    }

    private function applies(Request $request, Response $response): bool
    {
        if (! $request->isMethod('GET')
            || $request->user() !== null
            || $response->getStatusCode() !== 200
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || ! is_string($response->getContent())) {
            return false;
        }

        $this->settings->apply();

        return config('guide.login_link.enabled', true)
            && GuideReader::publicPagesOn()
            && $request->routeIs((string) config('guide.login_link.route', 'login'))
            && GuidePage::published()->where('is_public', true)->whereHas('chapter', fn ($q) => $q->active())->exists();
    }
}

<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Support\Assets;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds "Need help? Read the guide" under the log in form, without changing
 * the app's views. The link copies the class of a link already in the form
 * (such as "Forgot password?") so it looks like the rest of the screen.
 * Shown only to visitors, and only when at least one guide page is public.
 */
class AddGuideLinkToLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->applies($request, $response)) {
            return $response;
        }

        $html = (string) $response->getContent();
        $action = preg_quote(route((string) config('guide.login_link.route', 'login'), [], false), '#');

        if (! preg_match('#<form\b[^>]*action="(?:https?://[^"/]+)?'.$action.'"[^>]*>.*?</form>#is', $html, $form, PREG_OFFSET_CAPTURE)) {
            return $response;
        }

        preg_match('#<a\b[^>]*\bclass="([^"]+)"#i', $form[0][0], $link);
        $class = e($link[1] ?? 'g-login-link-a');
        $snippet = '<p class="g-login-link"><a href="'.e(route('guide.index')).'" class="'.$class.'">'
            .e((string) config('guide.login_link.text', 'Need help? Read the guide')).'</a></p>';
        $end = $form[0][1] + strlen($form[0][0]);
        $html = substr($html, 0, $end).$snippet.substr($html, $end);
        $style = '<link rel="stylesheet" href="'.e(Assets::url('login.css')).'">';
        $html = stripos($html, '</head>') !== false ? preg_replace('#</head>#i', $style.'</head>', $html, 1) : $style.$html;

        $response->setContent($html);

        return $response;
    }

    private function applies(Request $request, Response $response): bool
    {
        return config('guide.login_link.enabled', true)
            && GuideReader::publicPagesOn()
            && $request->isMethod('GET')
            && $request->user() === null
            && $response->getStatusCode() === 200
            && str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            && $request->routeIs((string) config('guide.login_link.route', 'login'))
            && GuidePage::published()->where('is_public', true)->whereHas('chapter', fn ($q) => $q->active())->exists();
    }
}

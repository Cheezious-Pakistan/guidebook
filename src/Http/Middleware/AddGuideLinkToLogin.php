<?php

namespace Cheezious\Guide\Http\Middleware;

use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Support\Assets;
use Cheezious\Guide\Support\Installed;
use Cheezious\Guide\Support\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Adds "Need help? Read the guide" to the log in screen, without changing the
 * app's views: under the log in form (after its submit button when that sits
 * outside the form, copying the class of a link in the form, such as "Forgot
 * password?", so it looks like the rest of the screen), at the top right of the
 * page, or at the bottom. Shown only to visitors, and only when at least one
 * guide page is public.
 *
 * It never breaks the page: before the guide is migrated, or on any error,
 * the page is sent as the app made it.
 */
class AddGuideLinkToLogin
{
    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            Installed::isolated(function () use ($request, $response) {
                if ($this->applies($request, $response)) {
                    $response->setContent($this->inject((string) $response->getContent()));
                }
            });
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    /** Adds the package's stylesheets to the page head (or the top of the page when it has none). */
    public static function withStyles(string $html, array $files): string
    {
        $links = implode('', array_map(fn ($file) => '<link rel="stylesheet" href="'.e(Assets::url($file)).'"'.Assets::nonce().'>', $files));
        $at = stripos($html, '</head>');

        return $at === false ? $links.$html : substr_replace($html, $links, $at, 0);
    }

    /** Whether a response is a whole HTML page the guide may add to. */
    public static function isHtmlPage(Request $request, Response $response): bool
    {
        return $request->isMethod('GET')
            && $response->getStatusCode() === 200
            && ! $response instanceof StreamedResponse
            && ! $response instanceof BinaryFileResponse
            && str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html')
            && ! $response->headers->has('Content-Encoding')
            && is_string($response->getContent())
            && stripos($response->getContent(), '</body>') !== false;
    }

    private function inject(string $html): string
    {
        $action = preg_quote(route((string) config('guide.login_link.route', 'login'), [], false), '#');
        $hasForm = (bool) preg_match('#<form\b[^>]*action="(?:https?://[^"/]+)?'.$action.'"[^>]*>.*?</form>#is', $html, $form, PREG_OFFSET_CAPTURE);
        $position = (string) config('guide.login_link.position', 'form');
        $position = in_array($position, ['form', 'top', 'bottom'], true) ? $position : 'form';

        if ($position === 'form' && ! $hasForm) {
            $position = 'bottom';
        }

        preg_match('#<a\b[^>]*\bclass="([^"]+)"#i', $hasForm ? $form[0][0] : '', $link);
        $snippet = '<p class="g-login-link is-'.$position.'"><a href="'.e(route('guide.index')).'" class="'.e($link[1] ?? 'g-login-link-a').'">'
            .e((string) config('guide.login_link.text', 'Need help? Read the guide')).'</a></p>';

        $html = match ($position) {
            'form' => substr_replace($html, $snippet, $this->afterForm($html, $form), 0),
            'top' => (string) preg_replace('#<body\b[^>]*>#i', '$0'.$snippet, $html, 1),
            'bottom' => substr_replace($html, $snippet, (int) strripos($html, '</body>'), 0),
        };

        return self::withStyles($html, ['app-pages.css']);
    }

    /**
     * Where the link goes: after the form, or after its submit button when the
     * button sits outside the form (<button form="login-form">).
     */
    private function afterForm(string $html, array $form): int
    {
        $end = $form[0][1] + strlen($form[0][0]);

        if (preg_match('#<form\b[^>]*\bid="([^"]+)"#i', $form[0][0], $id)
            && ! preg_match('#<(?:button|input)\b[^>]*type="submit"#i', $form[0][0])
            && preg_match('#<(?:button\b[^>]*\bform="'.preg_quote($id[1], '#').'"[^>]*>.*?</button>|input\b[^>]*\bform="'.preg_quote($id[1], '#').'"[^>]*>)#is', $html, $button, PREG_OFFSET_CAPTURE, $end)) {
            return $button[0][1] + strlen($button[0][0]);
        }

        return $end;
    }

    private function applies(Request $request, Response $response): bool
    {
        // Cheap checks first: most requests stop here without touching the database
        if ($request->user() !== null
            || ! $request->routeIs((string) config('guide.login_link.route', 'login'))
            || ! self::isHtmlPage($request, $response)
            || ! Installed::guide()) {
            return false;
        }

        $this->settings->apply();

        return config('guide.login_link.enabled', true)
            && GuideReader::publicPagesOn()
            && GuidePage::published()->where('is_public', true)->whereHas('chapter', fn ($q) => $q->active())->exists();
    }
}

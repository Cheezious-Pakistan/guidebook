<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Support\Assets;
use Cheezious\Guide\Support\Theme;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

class AssetController extends Controller
{
    public function __invoke(Request $request, string $file): Response
    {
        if ($file === 'theme.css') {
            $content = app(Theme::class)->css();
        } else {
            $path = Assets::path($file);
            // A file removed from vendor (a Dockerfile cleaning up) is missing, not a crash
            abort_if($path === null || ! is_readable($path), 404);
            $content = (string) file_get_contents($path);
        }

        $current = $request->query('v') === Assets::version($file);

        return response($content, 200, [
            'Content-Type' => Assets::type($file),
            'Cache-Control' => $current ? 'public, max-age=31536000, immutable' : 'public, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

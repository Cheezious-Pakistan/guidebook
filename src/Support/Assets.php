<?php

namespace Cheezious\Guide\Support;

use Illuminate\Support\Facades\Vite;

/**
 * The guide's browser files (built into dist/) and the theme stylesheet,
 * served by the package with content-hash addresses so they can be cached
 * for a year and the app never builds or publishes them.
 */
class Assets
{
    private const TYPES = [
        'js' => 'application/javascript; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'svg' => 'image/svg+xml',
    ];

    /** @var array<string,string>|null */
    private static ?array $manifest = null;

    public static function url(string $file): string
    {
        return route('guide.assets', $file).'?v='.self::version($file);
    }

    /** ' nonce="..."' when the app gives its scripts and styles a CSP nonce (Vite::useCspNonce), else ''. */
    public static function nonce(): string
    {
        $nonce = Vite::cspNonce();

        return $nonce ? ' nonce="'.e($nonce).'"' : '';
    }

    public static function version(string $file): string
    {
        return $file === 'theme.css' ? app(Theme::class)->version() : (self::manifest()[$file] ?? '0');
    }

    public static function path(string $file): ?string
    {
        return isset(self::manifest()[$file]) ? self::dist().'/'.$file : null;
    }

    /** @return array<int,string> */
    public static function files(): array
    {
        return array_keys(self::manifest());
    }

    public static function type(string $file): string
    {
        return self::TYPES[pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }

    /** @return array<string,string> */
    private static function manifest(): array
    {
        if (self::$manifest === null) {
            $path = self::dist().'/manifest.json';
            self::$manifest = is_file($path) ? (array) json_decode((string) file_get_contents($path), true) : [];
        }

        return self::$manifest;
    }

    private static function dist(): string
    {
        return dirname(__DIR__, 2).'/dist';
    }
}

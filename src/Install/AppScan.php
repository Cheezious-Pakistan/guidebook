<?php

namespace Cheezious\Guide\Install;

use Cheezious\Guide\Support\Theme;

/**
 * Reads an app's files to find what the guide should match: the layout most
 * pages use, the colours and font in its stylesheets, the height of its top
 * bar, the screens in its menu, permission seeders that delete what they do
 * not list, and the env variables behind its storage disk.
 *
 * Works on files only (no running app), so every finding says where it came from.
 */
final class AppScan
{
    private ?array $layout = null;

    private ?Css $css = null;

    public function __construct(public readonly string $base) {}

    /**
     * @return array{view:?string,uses:int,file:?string,section:string,title_section:?string,others:array<string,int>}
     */
    public function layout(): array
    {
        if ($this->layout !== null) {
            return $this->layout;
        }

        $counts = [];

        foreach ($this->views() as $file) {
            preg_match_all('/@extends\(\s*[\'"]([\w.\/-]+)[\'"]/', (string) file_get_contents($file), $m);

            foreach ($m[1] as $view) {
                $counts[$view] = ($counts[$view] ?? 0) + 1;
            }
        }

        $counts = array_filter($counts, fn ($view) => ! str_contains($view, '::') && $this->viewFile($view), ARRAY_FILTER_USE_KEY);
        arsort($counts);
        $view = array_key_first($counts);
        $file = $view ? $this->viewFile($view) : null;
        $text = $file ? (string) file_get_contents($file) : '';
        preg_match_all('/@yield\(\s*[\'"]([\w-]+)[\'"]/', $text, $m);
        $yields = array_values(array_unique($m[1]));
        $section = current(array_intersect(['content', 'main', 'body', 'page'], $yields))
            ?: (current(array_diff($yields, ['title', 'styles', 'scripts', 'css', 'js', 'head', 'meta'])) ?: 'content');

        return $this->layout = [
            'view' => $view,
            'uses' => $view ? $counts[$view] : 0,
            'file' => $file,
            'section' => $section,
            'title_section' => in_array('title', $yields, true) ? 'title' : null,
            'others' => array_filter(
                array_diff_key($counts, [$view => true]),
                fn ($v) => ! str_starts_with($v, 'errors.') && ! str_contains($v, 'mail'),
                ARRAY_FILTER_USE_KEY,
            ),
        ];
    }

    /** Local stylesheets the layout loads (asset(), url(), mix() and @vite). @return array<int,string> */
    public function stylesheets(): array
    {
        $text = $this->layoutText();
        $files = [];
        preg_match_all('/<link\b[^>]*href="\{\{\s*(?:asset|url|mix)\(\s*[\'"]\/?([^\'"]+\.css)[\'"]/', $text, $m);

        foreach ($m[1] as $path) {
            $files[] = $this->base.'/public/'.$path;
        }

        preg_match_all('/@vite\(\s*\[?([^)]*)\)/', $text, $vite);

        foreach ($vite[1] as $list) {
            preg_match_all('/[\'"]([^\'"]+\.css)[\'"]/', $list, $css);

            foreach ($css[1] as $path) {
                $files[] = $this->base.'/'.ltrim($path, '/');
            }
        }

        return array_values(array_unique(array_filter($files, 'is_file')));
    }

    /**
     * The guide's colours, corners and font as the app has them.
     *
     * @return array{values:array<string,mixed>,found:array<string,string>}
     */
    public function theme(): array
    {
        $css = $this->css();
        $values = $found = [];
        $set = function (string $key, $value, string $source) use (&$values, &$found) {
            if ($value !== null && ! isset($values[$key])) {
                $values[$key] = $value;
                $found[$key] = $source;
            }
        };
        $file = $this->stylesheets() ? $this->relative($this->stylesheets()[0]) : 'the stylesheets';
        $theme = new Theme;
        $dark = fn (?string $hex) => $hex !== null && $theme->contrast($hex, '#FFFFFF') >= 7;
        $light = fn (?string $hex) => $hex !== null && $theme->contrast($hex, '#000000') >= 15;

        foreach (['.btn-primary' => ['--bs-btn-bg', 'background-color', 'background']] as $selector => $props) {
            if ($color = $css->color($selector, $props)) {
                $set('accent', $color[0], "{$selector} {$color[1]} in {$file}");
            }
        }

        [$name, $hex] = $this->varColor(['primary', 'brand', 'accent', 'main', 'theme']);
        $set('accent', $hex, "{$name} in {$file}");
        [$name, $hex] = $this->varColor([], fn ($hex) => $this->saturation($hex) > .35 && $theme->contrast($hex, '#FFFFFF') > 1.3);
        $set('accent', $hex, "{$name}, the first brand colour, in {$file}");

        [$name, $hex] = $this->varColor(['accent', 'secondary', 'highlight'], fn ($hex) => $hex !== ($values['accent'] ?? null) && $this->saturation($hex) > .35);
        $set('mark', $hex, "{$name} in {$file}");

        if (($color = $css->color('body', ['color'])) && $dark($color[0])) {
            $set('ink', $color[0], "body color in {$file}");
        }
        [$name, $hex] = $this->varColor(['ink', 'text-dark', 'text', 'body-color', 'dark', 'black'], $dark);
        $set('ink', $hex, "{$name} in {$file}");

        foreach ($this->contentClasses() as $class) {
            if (($color = $css->color('.'.$class, ['background-color', 'background'])) && $light($color[0])) {
                $set('paper', $color[0], ".{$class} {$color[1]} in {$file}");
            }
        }
        if (($color = $css->color('body', ['background-color', 'background'])) && $light($color[0])) {
            $set('paper', $color[0], "body {$color[1]} in {$file}");
        }
        [$name, $hex] = $this->varColor(['paper', 'body-bg', 'app-bg', 'bg', 'background'], $light);
        $set('paper', $hex, "{$name} in {$file}");

        [$name, $hex] = $this->varColor(['surface', 'card-bg', 'sheet', 'panel-bg'], $light);
        $set('surface', $hex, "{$name} in {$file}");
        if (($color = $css->color('.card', ['background-color', 'background'])) && $light($color[0])) {
            $set('surface', $color[0], ".card {$color[1]} in {$file}");
        }

        [$name, $hex] = $this->varColor(['line', 'rule', 'border', 'border-color', 'divider'], fn ($hex) => $theme->contrast($hex, '#FFFFFF') < 2);
        $set('line', $hex, "{$name} in {$file}");

        [$name, $hex] = $this->varColor(['ink-muted', 'text-muted', 'muted', 'gray', 'grey'], fn ($hex) => $theme->contrast($hex, '#FFFFFF') >= 3);
        $set('muted', $hex, "{$name} in {$file}");

        if ($color = $css->color('.btn-danger', ['--bs-btn-bg', 'background-color', 'background'])) {
            $set('danger', $color[0], ".btn-danger {$color[1]} in {$file}");
        }
        [$name, $hex] = $this->varColor(['danger', 'error', 'red']);
        $set('danger', $hex, "{$name} in {$file}");

        if (($value = $css->value('.btn', ['border-radius'])) && ($px = Css::px($value[0])) !== null) {
            $set('radius', max(0, min(16, $px)), ".btn border-radius in {$file}");
        }
        foreach ($css->vars() as $var => $value) {
            if (preg_match('/^--([\w]+-)?(radius|border-radius)$/', $var) && ($px = Css::px($css->resolve($value))) !== null) {
                $set('radius', max(0, min(16, $px)), "{$var} in {$file}");
            }
        }

        if ($font = $css->value('body', ['font-family'])) {
            $family = trim(explode(',', $font[0])[0], " '\"");

            if ($family !== '' && ! in_array(strtolower($family), ['inherit', 'sans-serif', 'serif', 'system-ui', '-apple-system', 'monospace'], true)) {
                $set('font', $family, "body font-family in {$file}");
                $set('font_url', $this->fontUrl($family), 'web font link in '.$this->relative((string) $this->layout()['file']));
            }
        }

        return ['values' => $values, 'found' => $found];
    }

    /**
     * Height of the app's sticky top bar and the padding around its content.
     *
     * @return array{offset_top:array{0:?int,1:?string},gutter:array{0:?int,1:?string}}
     */
    public function offsets(): array
    {
        $css = $this->css();
        $top = [null, null];
        preg_match_all('/<(?:header|nav|div|aside)\b[^>]*\bclass="([^"]*)"/', $this->layoutText(), $m);
        $classes = array_values(array_filter(array_unique(array_merge(...array_map(
            fn ($c) => preg_split('/\s+/', $this->staticClasses($c)),
            $m[1] ?: [''],
        )))));
        // Top-bar-like names first
        usort($classes, fn ($a, $b) => (int) ! preg_match('/topbar|top-bar|navbar|header|appbar/', $a) <=> (int) ! preg_match('/topbar|top-bar|navbar|header|appbar/', $b));
        $stays = false;

        foreach ($classes as $class) {
            // Things that stick inside the sidebar or float over the page do not push the content down
            if (preg_match('/sidebar|sidenav|side-nav|drawer|offcanvas|modal|dropdown|toast|popover|tooltip|overlay|backdrop/', $class)) {
                continue;
            }

            $position = $css->value('.'.$class, ['position']);

            if (! $position || ! preg_match('/sticky|fixed/', $position[0])) {
                continue;
            }

            $height = $css->value('.'.$class, ['height']);

            if ($height && ($px = Css::px($height[0])) !== null) {
                $top = [$px, ".{$class} height"];
                break;
            }

            // A fixed sidebar is as tall as the window; anything else fixed at the top leaves the height unknown
            $stays = $stays || ! ($height && preg_match('/^(100(vh|%|dvh)|auto)$/', trim($height[0])));
        }

        if ($top[0] === null && ! $stays && $classes) {
            $top = [0, 'nothing in the layout stays fixed at the top'];
        }

        $gutter = [null, null];

        foreach ($this->contentClasses() as $class) {
            if ($padding = $css->value('.'.$class, ['padding-left', 'padding-inline', 'padding'])) {
                $parts = preg_split('/\s+/', trim($padding[0]));
                $px = Css::px($padding[1] === 'padding' ? ($parts[1] ?? $parts[0]) : $parts[0]);

                if ($px !== null) {
                    $gutter = [$px, ".{$class} {$padding[1]}"];
                    break;
                }
            }
        }

        return ['offset_top' => $top, 'gutter' => $gutter];
    }

    /**
     * Permission seeders that delete modules or permissions they do not list.
     *
     * @return array<int,string> "path:line"
     */
    public function seederRisks(): array
    {
        $risks = [];

        foreach (glob($this->base.'/database/seeders/*.php') ?: [] as $file) {
            $text = (string) file_get_contents($file);
            // Deletes what it does not list, empties the tables, or sets a role to a fixed list
            preg_match_all('/\b(?:Module|Permission)::whereNotIn\((?:(?!;\s*\n).){0,300}?->(?:delete|forceDelete|each)\(|\b(?:Module|Permission)::(?:query\(\)->)?(?:truncate|delete)\(|DB::table\(\s*[\'"](?:modules|permissions|role_has_permissions)[\'"]\s*\)->(?:truncate|delete)\(|->syncPermissions\(\s*\[/s', $text, $m, PREG_OFFSET_CAPTURE);

            foreach ($m[0] as [, $offset]) {
                $risks[] = $this->relative($file).':'.(substr_count(substr($text, 0, $offset), "\n") + 1);
            }
        }

        return $risks;
    }

    /**
     * The env variables config/filesystems.php reads for the default disk and for $disk.
     *
     * @return array{default:?string,disk:array<string,string>}
     */
    public function storageEnv(string $disk): array
    {
        $text = (string) @file_get_contents($this->base.'/config/filesystems.php');
        preg_match("/'default'\s*=>\s*env\(\s*'([A-Z0-9_]+)'/", $text, $default);
        $env = [];

        if (preg_match("/'".preg_quote($disk, '/')."'\s*=>\s*\[/", $text, $start, PREG_OFFSET_CAPTURE)) {
            $from = $start[0][1] + strlen($start[0][0]);
            $block = substr($text, $from, $this->closing($text, $from - 1) - $from);
            preg_match_all("/'([a-z_]+)'\s*=>\s*env\(\s*'([A-Z0-9_]+)'/", $block, $m, PREG_SET_ORDER);

            foreach ($m as [, $key, $name]) {
                $env[$key] = $name;
            }
        }

        return ['default' => $default[1] ?? null, 'disk' => $env];
    }

    public function layoutText(): string
    {
        $file = $this->layout()['file'];

        return $file ? (string) file_get_contents($file) : '';
    }

    public function viewFile(string $view): ?string
    {
        $file = $this->base.'/resources/views/'.str_replace('.', '/', $view).'.blade.php';

        return is_file($file) ? $file : null;
    }

    public function relative(string $file): string
    {
        return ltrim(str_replace($this->base, '', $file), '/');
    }

    /** @return array<int,string> */
    public function views(): array
    {
        $dir = $this->base.'/resources/views';

        if (! is_dir($dir)) {
            return [];
        }

        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with($file->getFilename(), '.blade.php') && ! str_contains($file->getPathname(), '/vendor/')) {
                $files[] = $file->getPathname();
            }
        }

        sort($files);

        return $files;
    }

    /** Class names written in a class attribute, without Blade expressions. */
    public function staticClasses(string $class): string
    {
        return trim((string) preg_replace(['/\{\{.*?\}\}/s', '/@\w+(\([^)]*\))?/', '/\s+/'], ['', '', ' '], $class));
    }

    private function css(): Css
    {
        return $this->css ??= new Css(implode("\n", array_map('file_get_contents', $this->stylesheets())));
    }

    /**
     * The first :root colour variable named like one of $names (or any, when $names is empty) that $accept allows.
     *
     * @param  array<int,string>  $names
     * @return array{0:?string,1:?string} [variable, #RRGGBB]
     */
    private function varColor(array $names, ?callable $accept = null): array
    {
        $css = $this->css();

        foreach ($names ?: [''] as $wanted) {
            foreach ($css->vars() as $var => $value) {
                $name = substr($var, 2);
                $matches = ! preg_match('/sidebar|nav|topbar|header|footer|modal|btn|button|shadow|focus|hover|glow|overlay|tint|soft|light/', $name)
                    && ($wanted === '' || $name === $wanted || str_ends_with($name, '-'.$wanted));
                $hex = $matches ? Css::hex($css->resolve($value)) : null;

                if ($hex !== null && ($accept === null || $accept($hex))) {
                    return [$var, $hex];
                }
            }
        }

        return [null, null];
    }

    /** Classes of the elements that enclose @yield of the content section, nearest first. @return array<int,string> */
    private function contentClasses(): array
    {
        $text = $this->layoutText();
        $at = strpos($text, "@yield('".$this->layout()['section']."'");

        if ($at === false) {
            return [];
        }

        $open = [];
        preg_match_all('/<(\/?)([a-zA-Z][\w-]*)\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>/', substr($text, 0, $at), $tags, PREG_SET_ORDER);

        foreach ($tags as [$tag, $closing, $name, $attributes]) {
            $name = strtolower($name);

            if (in_array($name, ['area', 'base', 'br', 'col', 'embed', 'hr', 'img', 'input', 'link', 'meta', 'source', 'track', 'wbr'], true) || str_ends_with($tag, '/>')) {
                continue;
            }

            if ($closing) {
                while ($open && array_pop($open)[0] !== $name) {
                    // unclosed children end with their parent
                }
            } else {
                $open[] = [$name, preg_match('/\bclass="([^"]*)"/', $attributes, $c) ? $this->staticClasses($c[1]) : ''];
            }
        }

        $classes = [];

        foreach (array_reverse($open) as [, $class]) {
            foreach (preg_split('/\s+/', $class) as $name) {
                if ($name !== '' && ! preg_match('/^(d|flex|p|m|px|py|pt|pb|mt|mb|ms|me|col|row|container|bg|overflow|w|h|gap|align|justify)(-|$)/', $name)) {
                    $classes[] = $name;
                }
            }
        }

        return array_values(array_unique($classes));
    }

    private function fontUrl(string $family): ?string
    {
        $slug = str_replace(' ', '+', $family);
        preg_match_all('/href="(https:\/\/fonts\.(?:googleapis\.com|bunny\.net)\/css2?\?[^"]+)"/', $this->layoutText(), $m);

        foreach ($m[1] as $url) {
            if (str_contains($url, 'family='.$slug)) {
                return html_entity_decode($url);
            }
        }

        return null;
    }

    private function saturation(string $hex): float
    {
        [$r, $g, $b] = [hexdec(substr($hex, 1, 2)) / 255, hexdec(substr($hex, 3, 2)) / 255, hexdec(substr($hex, 5, 2)) / 255];
        [$max, $min] = [max($r, $g, $b), min($r, $g, $b)];
        $l = ($max + $min) / 2;

        return $max === $min ? 0.0 : ($max - $min) / (1 - abs(2 * $l - 1));
    }

    /** Offset of the bracket that closes the one at $open. */
    private function closing(string $text, int $open): int
    {
        for ($i = $open, $level = 0, $n = strlen($text); $i < $n; $i++) {
            $level += $text[$i] === '[' ? 1 : ($text[$i] === ']' ? -1 : 0);

            if ($level === 0) {
                return $i;
            }
        }

        return $n;
    }
}

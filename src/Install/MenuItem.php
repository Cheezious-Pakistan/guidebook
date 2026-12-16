<?php

namespace Cheezious\Guide\Install;

/**
 * The app's menu: its links (for the guide's "Go to" screens) and a Guide item
 * that looks like the others.
 *
 * The menu is the layout file (or a view it includes) with the most menu
 * links. The Guide item is a copy of the last top-level item, with the guide's
 * address, a book icon, the label "Guide" and @guidecan('view_guide') around
 * it. It goes where the menu's own container closes, after every section, so
 * no section's permission check hides it.
 */
final class MenuItem
{
    private const OPENERS = 'can|canany|canModule|canAnyModule|if|unless|auth|role|hasrole|hasanyrole|permission|guidecan';

    private const PERMISSION_OPENERS = ['can', 'canany', 'canmodule', 'canAnyModule', 'permission', 'guidecan'];

    public function __construct(private readonly AppScan $scan) {}

    /** The view that already links to the guide, if any. */
    public function present(): ?string
    {
        foreach ($this->scan->views() as $file) {
            if (preg_match('/route\(\s*[\'"]guide\.index[\'"]/', (string) file_get_contents($file))) {
                return $this->scan->relative($file);
            }
        }

        return null;
    }

    /**
     * Guide links in the app's views, for guide:uninstall: the item guide:install
     * adds (inside @guidecan('view_guide'), and @if (Route::has('guide.index')) in
     * 0.4 and later) can be taken out; any other link is left for a person.
     *
     * @return array<int,array{file:string,line:int,manual:bool,from:int,to:int}>
     */
    public function removals(): array
    {
        $items = [];

        foreach ($this->scan->views() as $file) {
            $lines = explode("\n", str_replace("\r\n", "\n", (string) file_get_contents($file)));

            foreach ($lines as $i => $line) {
                if (! preg_match('/route\(\s*[\'"]guide\.index[\'"]\s*\)/', $line)) {
                    continue;
                }

                $items[] = ['file' => $this->scan->relative($file), 'line' => $i + 1] + $this->itemAround($lines, $i);
            }
        }

        return $items;
    }

    /** Takes out an item removals() found, with the blank line guide:install put before it. */
    public function remove(array $item): void
    {
        $path = $this->scan->base.'/'.$item['file'];
        $text = (string) file_get_contents($path);
        $eol = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $text);
        [$from, $to] = [$item['from'], $item['to']];

        // apply() puts a blank line before the item, or keeps the one there and adds one after
        if ($from > 0 && trim($lines[$from - 1]) === '') {
            $from--;
        }

        array_splice($lines, $from, $to - $from + 1);
        file_put_contents($path, implode($eol, $lines));
    }

    /** @return array{manual:bool,from:int,to:int} the lines of the installed item around the link on line $at */
    private function itemAround(array $lines, int $at): array
    {
        $manual = ['manual' => true, 'from' => $at, 'to' => $at];
        $trimmed = array_map('trim', $lines);
        $start = $at;

        while ($start > 0 && ! str_starts_with($trimmed[$start], '<a')) {
            $start--;
        }

        $end = $at;

        while ($end < count($lines) - 1 && ! str_contains($trimmed[$end], '</a>')) {
            $end++;
        }

        if ($start < 1 || $trimmed[$start - 1] !== "@guidecan('view_guide')" || ($trimmed[$end + 1] ?? null) !== '@endguidecan') {
            return $manual;
        }

        [$from, $to] = [$start - 1, $end + 1];

        if ($from > 0 && $trimmed[$from - 1] === "@if (Route::has('guide.index'))" && ($trimmed[$to + 1] ?? null) === '@endif') {
            [$from, $to] = [$from - 1, $to + 1];
        }

        return ['manual' => false, 'from' => $from, 'to' => $to];
    }

    /**
     * Where the Guide item goes and what it looks like.
     *
     * @return array{file:string,line:int,snippet:string,template:string,gap:bool}|null line: 1-based, the item goes before it
     */
    public function plan(): ?array
    {
        $menu = $this->menuFile();

        if ($menu === null) {
            return null;
        }

        [$file, $lines, $blocks] = $menu;
        $top = min(array_column($blocks, 'indent'));
        $level = array_values(array_filter($blocks, fn ($b) => $b['indent'] === $top));
        $simple = array_values(array_filter($level, fn ($b) => ! str_contains($b['inner'], '$')));
        $gated = array_values(array_filter($simple ?: $level, fn ($b) => $b['opener'] !== null && in_array(strtolower($b['opener']), array_map('strtolower', self::PERMISSION_OPENERS), true)));
        $template = end($gated) ?: end($simple) ?: end($level);
        $at = $this->insertionLine($lines, max(array_column($blocks, 'to')), $top);

        return [
            'file' => $this->scan->relative($file),
            'line' => $at + 1,
            'snippet' => $this->clone($lines, $template, $blocks),
            'template' => $template['label'],
            // Blank line before the item when the menu puts one between its items
            'gap' => $template['from'] > 0 && trim($lines[$template['from'] - 1]) === '',
        ];
    }

    /** Adds the planned item to the menu file, with the blank lines around it the file already uses. */
    public function apply(array $plan): void
    {
        $path = $this->scan->base.'/'.$plan['file'];
        $text = (string) file_get_contents($path);
        $eol = str_contains($text, "\r\n") ? "\r\n" : "\n";
        $lines = explode($eol, $text);
        $at = $plan['line'] - 1;
        $previousBlank = $at > 0 && trim($lines[$at - 1]) === '';
        $insert = explode("\n", $plan['snippet']);

        if (($plan['gap'] ?? false) && ! $previousBlank) {
            array_unshift($insert, '');
        } elseif ($previousBlank) {
            $insert[] = '';
        }
        array_splice($lines, $at, 0, $insert);

        file_put_contents($path, implode($eol, $lines));
    }

    /**
     * Screens the menu links to: route name => label, in menu order.
     *
     * @return array<string,string>
     */
    public function links(): array
    {
        $links = [];

        $anchors = array_merge([], ...array_map(fn ($file) => $this->anchors((string) file_get_contents($file)), $this->files()));
        // Menu items first, so a screen gets its menu name rather than a logo's
        usort($anchors, fn ($a, $b) => $b['menu'] <=> $a['menu']);

        foreach ($anchors as $anchor) {
            if ($anchor['label'] !== '' && ! $anchor['brand'] && ! preg_match('/^(guide\.|logout|login|register|password\.|verification\.)/', $anchor['route'])) {
                $links[$anchor['route']] ??= $anchor['label'];
            }
        }

        return $links;
    }

    /** @return array{0:string,1:array<int,string>,2:array<int,array>}|null */
    private function menuFile(): ?array
    {
        $best = null;

        foreach ($this->files() as $file) {
            $text = (string) file_get_contents($file);
            $lines = explode("\n", str_replace("\r\n", "\n", $text));
            $blocks = array_map(fn ($a) => $this->block($lines, $a), array_values(array_filter($this->anchors($text), fn ($a) => $a['menu'])));

            if ($blocks && ($best === null || count($blocks) > count($best[2]))) {
                $best = [$file, $lines, $blocks];
            }
        }

        return $best;
    }

    /** The layout and the views it includes. @return array<int,string> */
    private function files(): array
    {
        $layout = $this->scan->layout()['file'];

        if ($layout === null) {
            return [];
        }

        $files = [$layout];
        preg_match_all('/@include(?:If|When|Unless|First)?\(\s*(?:[^\'"]+,\s*)?[\'"]([\w.\/-]+)[\'"]/', (string) file_get_contents($layout), $m);

        foreach ($m[1] as $view) {
            if ($file = $this->scan->viewFile($view)) {
                $files[] = $file;
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * Links to named routes: route, label, whether it looks like a menu item, lines.
     *
     * @return array<int,array{route:string,label:string,menu:bool,brand:bool,start:int,end:int,inner:string}>
     */
    private function anchors(string $text): array
    {
        $text = str_replace("\r\n", "\n", $text);
        preg_match_all('/<a\b((?:[^>"\']|"[^"]*"|\'[^\']*\')*)>(.*?)<\/a>/s', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        $anchors = [];

        foreach ($m as $match) {
            [$whole, $offset] = $match[0];
            $attributes = $match[1][0];

            if (! preg_match('/\bhref="\{\{\s*route\(\s*[\'"]([\w.-]+)[\'"]\s*\)\s*\}\}"/', $attributes, $route)) {
                continue;
            }

            $classes = preg_match('/\bclass="([^"]*)"/', $attributes, $c) ? $this->scan->staticClasses($c[1]) : '';
            $tokens = preg_split('/\s+/', $classes);
            $brand = (bool) preg_grep('/brand|logo/', $tokens);
            $menu = (bool) preg_grep('/nav|menu|sidebar/', $tokens) && ! $brand && ! preg_grep('/btn|dropdown-item/', $tokens);
            $label = trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('/\{\{.*?\}\}|@\w+(\([^)]*\))?/s', '', $match[2][0]))));

            if ($label === '' && preg_match('/\{\{\s*__\(\s*[\'"]([^\'"]+)[\'"]/', $match[2][0], $t)) {
                $label = $t[1];
            }

            $start = substr_count(substr($text, 0, $offset), "\n");
            $anchors[] = [
                'route' => $route[1],
                'label' => $label,
                'menu' => $menu,
                'brand' => $brand,
                'start' => $start,
                'end' => $start + substr_count($whole, "\n"),
                'inner' => $match[2][0],
            ];
        }

        return $anchors;
    }

    /**
     * The anchor with the permission check right around it, if there is one.
     *
     * @param  array<int,string>  $lines
     */
    private function block(array $lines, array $anchor): array
    {
        $prev = $anchor['start'] - 1;
        $next = $anchor['end'] + 1;

        while ($prev >= 0 && trim($lines[$prev]) === '') {
            $prev--;
        }

        while ($next < count($lines) && trim($lines[$next]) === '') {
            $next++;
        }

        $opener = $prev >= 0 && preg_match('/^@('.self::OPENERS.')\b/i', trim($lines[$prev]), $o) ? $o[1] : null;
        $wrapped = $opener !== null && $next < count($lines)
            && preg_match('/^@end'.preg_quote($opener, '/').'\b/i', trim($lines[$next]));
        $start = $wrapped ? $prev : $anchor['start'];

        return $anchor + [
            'opener' => $wrapped ? $opener : null,
            'from' => $start,
            'to' => $wrapped ? $next : $anchor['end'],
            'indent' => $this->indent($lines[$start]),
        ];
    }

    /** Index of the line the item goes before: where the menu's container closes. */
    private function insertionLine(array $lines, int $lastEnd, int $top): int
    {
        for ($i = $lastEnd + 1; $i < count($lines); $i++) {
            $line = trim($lines[$i]);
            $indent = $this->indent($lines[$i]);

            // A line further out than the items, or a closing tag at their level, closes the menu
            if ($line !== '' && ($indent < $top || (str_starts_with($line, '</') && $indent <= $top))) {
                return $i;
            }
        }

        return count($lines);
    }

    private function clone(array $lines, array $template, array $blocks): string
    {
        $base = (string) preg_replace('/\S.*$/', '', $lines[$template['from']]);
        $anchor = implode("\n", array_slice($lines, $template['start'], $template['end'] - $template['start'] + 1));
        $anchor = $this->retarget($anchor);

        if ($template['opener'] !== null) {
            $body = $anchor;
        } else {
            $unit = $this->unit($lines, $blocks, str_contains($base, "\t"));
            $body = implode("\n", array_map(fn ($line) => $line === '' ? '' : $unit.$line, explode("\n", $anchor)));
        }

        $unit = $this->unit($lines, $blocks, str_contains($base, "\t"));
        $body = implode("\n", array_map(fn ($line) => $line === '' ? '' : $unit.$line, explode("\n", $body)));

        // Route::has: removing the package later must not break the app's layout
        return $base."@if (Route::has('guide.index'))\n"
            .$base.$unit."@guidecan('view_guide')\n".$body."\n".$base.$unit."@endguidecan\n"
            .$base.'@endif';
    }

    /** The copied link, pointed at the guide. */
    private function retarget(string $anchor): string
    {
        $anchor = (string) preg_replace('/route\(\s*[\'"][\w.-]+[\'"]\s*\)/', "route('guide.index')", $anchor, 1);
        $anchor = (string) preg_replace(
            '/(?:request\(\)->routeIs|Route::is|request\(\)->is)\([^)]*\)(?:\s*\|\|\s*(?:request\(\)->routeIs|Route::is|request\(\)->is)\([^)]*\))*/',
            "request()->routeIs('guide.*')",
            $anchor,
        );
        $anchor = (string) preg_replace('/\s+(?:id|data-tour|data-intro|data-step)="[^"]*"/', '', $anchor);
        $anchor = (string) preg_replace('/\s+aria-current="page"/', '', $anchor);
        // Tooltips (collapsed sidebars show only these) name the guide too
        $anchor = (string) preg_replace('/(\s(?:title|aria-label|data-bs-title|data-bs-original-title|data-tooltip|data-tippy-content)=")[^"]*"/', '$1Guide"', $anchor);
        $anchor = (string) preg_replace(
            ['/\bbi bi-[\w-]+/', '/\b(fa-solid|fa-regular|fa-light|fa-thin|fa-duotone|fas|far|fal|fa)(\s+)fa-[\w-]+/', '/\bbx bx-[\w-]+/', '/\bti ti-[\w-]+/'],
            ['bi bi-book', '$1$2fa-book', 'bx bx-book', 'ti ti-book'],
            $anchor,
            1,
        );

        $labelled = false;
        preg_match('/<a\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/', $anchor, $tag, PREG_OFFSET_CAPTURE);
        $open = $tag[0][1] + strlen($tag[0][0]) - 1;
        $head = substr($anchor, 0, $open + 1);
        $inner = (string) preg_replace_callback('/>(\s*)([^<>{}@\s][^<>{}]*?)(\s*)</', function ($m) use (&$labelled) {
            if ($labelled) {
                return $m[0];
            }
            $labelled = true;

            return '>'.$m[1].'Guide'.$m[3].'<';
        }, substr($anchor, $open), 1);

        if (! $labelled) {
            $inner = (string) preg_replace('/\{\{\s*__\(\s*[\'"][^\'"]*[\'"]\s*\)\s*\}\}/', "{{ __('Guide') }}", $inner, 1);
        }

        return $head.substr($inner, 1);
    }

    /** One level of indentation, as the menu file writes it. */
    private function unit(array $lines, array $blocks, bool $tabs): string
    {
        foreach ($blocks as $block) {
            if ($block['opener'] !== null) {
                $outer = (string) preg_replace('/\S.*$/', '', $lines[$block['from']]);
                $inner = (string) preg_replace('/\S.*$/', '', $lines[$block['start']]);

                if (strlen($inner) > strlen($outer) && str_starts_with($inner, $outer)) {
                    return substr($inner, strlen($outer));
                }
            }
        }

        return $tabs ? "\t" : '    ';
    }

    private function indent(string $line): int
    {
        return strlen(str_replace("\t", '    ', (string) preg_replace('/\S.*$/', '', $line)));
    }
}

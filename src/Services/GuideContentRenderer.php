<?php

namespace Cheezious\Guide\Services;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

/**
 * Turns stored guide content into HTML and plain text.
 *
 * Content is structured JSON (Tiptap/ProseMirror documents inside blocks),
 * never raw HTML: every text value is escaped here and only known nodes,
 * marks and safe links are written, so editors cannot inject markup.
 */
class GuideContentRenderer
{
    private const LIST_TAGS = ['bulletList' => 'ul', 'orderedList' => 'ol'];

    public function richText(mixed $doc): HtmlString
    {
        return new HtmlString(is_array($doc) ? $this->nodes($doc['content'] ?? []) : '');
    }

    /**
     * Plain text of the given blocks, for search.
     */
    public function plainText(array $blocks): string
    {
        $parts = [];

        foreach ($blocks as $block) {
            $data = is_array($block['data'] ?? null) ? $block['data'] : [];

            foreach (['text', 'title', 'label', 'alt', 'caption'] as $key) {
                if (is_string($data[$key] ?? null)) {
                    $parts[] = $data[$key];
                }
            }

            $parts[] = $this->docText($data['doc'] ?? null);
            array_push($parts, ...$this->markerText($data['markers'] ?? null));

            foreach (is_array($data['items'] ?? null) ? $data['items'] : [] as $item) {
                $parts[] = is_string($item['title'] ?? null) ? $item['title'] : '';
                $parts[] = $this->docText($item['doc'] ?? null);
                array_push($parts, ...$this->markerText($item['markers'] ?? null));
            }
        }

        // Titles and headings get a full stop so snippets read as sentences.
        $sentences = array_map(
            fn (string $part) => preg_match('/[.!?:]$/u', $part) ? $part : $part.'.',
            array_filter(array_map(fn ($part) => trim(preg_replace('/\s+/u', ' ', $part)), $parts), 'strlen')
        );

        return implode(' ', $sentences);
    }

    /**
     * URL of an app screen by route name, or null when the route is
     * unknown or needs parameters.
     */
    public function screenUrl(mixed $routeName): ?string
    {
        if (! is_string($routeName) || ! Route::has($routeName)) {
            return null;
        }

        $route = Route::getRoutes()->getByName($routeName);

        return $route->parameterNames() === [] ? route($routeName) : null;
    }

    /**
     * @return array<int,string>
     */
    private function markerText(mixed $markers): array
    {
        $parts = [];

        foreach (is_array($markers) ? $markers : [] as $marker) {
            foreach (['title', 'text'] as $key) {
                if (is_string($marker[$key] ?? null)) {
                    $parts[] = $marker[$key];
                }
            }
        }

        return $parts;
    }

    private function docText(mixed $doc): string
    {
        if (! is_array($doc)) {
            return '';
        }

        $type = $doc['type'] ?? null;

        if ($type === 'text') {
            return is_string($doc['text'] ?? null) ? $doc['text'] : '';
        }

        if ($type === 'hardBreak') {
            return ' ';
        }

        $text = '';

        foreach (is_array($doc['content'] ?? null) ? $doc['content'] : [] as $child) {
            $text .= $this->docText($child);
        }

        return in_array($type, ['paragraph', 'listItem'], true) ? $text.' ' : $text;
    }

    private function nodes(mixed $nodes): string
    {
        if (! is_array($nodes)) {
            return '';
        }

        return implode('', array_map(fn ($node) => is_array($node) ? $this->node($node) : '', $nodes));
    }

    private function node(array $node): string
    {
        $inner = fn () => $this->nodes($node['content'] ?? []);

        return match ($node['type'] ?? null) {
            'paragraph' => '<p>'.$inner().'</p>',
            'bulletList', 'orderedList' => '<'.self::LIST_TAGS[$node['type']].'>'.$inner().'</'.self::LIST_TAGS[$node['type']].'>',
            'listItem' => '<li>'.$inner().'</li>',
            'hardBreak' => '<br>',
            'text' => $this->text($node),
            default => '',
        };
    }

    private function text(array $node): string
    {
        $html = e(is_string($node['text'] ?? null) ? $node['text'] : '');

        foreach (is_array($node['marks'] ?? null) ? $node['marks'] : [] as $mark) {
            $html = match ($mark['type'] ?? null) {
                'bold' => '<strong>'.$html.'</strong>',
                'italic' => '<em>'.$html.'</em>',
                'link' => $this->link($html, $mark['attrs']['href'] ?? null),
                default => $html,
            };
        }

        return $html;
    }

    private function link(string $html, mixed $href): string
    {
        $url = $this->safeUrl($href);

        if ($url === null) {
            return $html;
        }

        $external = ! str_starts_with($url, '/');

        return '<a href="'.e($url).'"'.($external ? ' target="_blank" rel="noopener noreferrer"' : '').'>'.$html.'</a>';
    }

    /**
     * Only web links, mail links and paths inside the app are kept.
     */
    private function safeUrl(mixed $href): ?string
    {
        // Browsers drop tabs and line breaks inside links ("/<tab>/site" opens //site)
        if (! is_string($href) || ($href = trim($href)) === '' || preg_match('/[\x00-\x1F\x7F]/', $href)) {
            return null;
        }

        // A path in the app; "//site" and "/\site" open another site
        if (preg_match('#^/(?![/\\\\])#', $href)) {
            return $href;
        }

        $scheme = strtolower((string) parse_url($href, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https', 'mailto'], true) ? $href : null;
    }
}

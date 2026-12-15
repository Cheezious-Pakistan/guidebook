<?php

namespace Cheezious\Guide\Services;

use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What each reader may see in the guide.
 *
 * Pages, blocks and picture points list who they are meant for in visible_to
 * (see GuideReader); public pages are also open to visitors who are not
 * logged in. Only published pages in active chapters are read.
 */
class GuideService
{
    /** Search results returned at most. */
    public const SEARCH_LIMIT = 30;

    private const SNIPPET_BEFORE = 70;

    private const SNIPPET_AFTER = 110;

    public function __construct(private readonly GuideContentRenderer $content) {}

    /**
     * Chapters and pages the reader may open, numbered in reading order.
     * Chapters without a visible page are left out.
     *
     * @return Collection<int,array{chapter:GuideChapter,number:int,pages:array<int,array{page:GuidePage,number:string}>}>
     */
    public function contents(GuideReader $reader): Collection
    {
        $chapters = GuideChapter::active()
            ->with(['pages' => fn ($q) => $q->published()
                ->when(! $reader->canOpenGuide, fn ($q) => $q->where('is_public', true))
                ->select(['id', 'guide_chapter_id', 'title', 'slug', 'summary', 'visible_to', 'is_public', 'sort_order'])])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $contents = collect();

        foreach ($chapters as $chapter) {
            $pages = $chapter->pages->filter(fn (GuidePage $page) => $reader->canSeePage($page->is_public, $page->visible_to))->values();

            if ($pages->isEmpty()) {
                continue;
            }

            $number = $contents->count() + 1;

            $contents->push([
                'chapter' => $chapter,
                'number' => $number,
                'pages' => $pages->map(fn (GuidePage $page, int $i) => [
                    'page' => $page,
                    'number' => $number.'.'.($i + 1),
                ])->all(),
            ]);
        }

        return $contents;
    }

    /**
     * Where a page sits in the reader's contents, with the pages around it,
     * or null when the reader may not open it.
     *
     * @return array{chapter_number:int,number:string,previous:?array,next:?array}|null
     */
    public function locate(Collection $contents, GuidePage $page): ?array
    {
        $flat = $contents->flatMap(fn (array $entry) => array_map(
            fn (array $item) => $item + ['chapter' => $entry['chapter'], 'chapter_number' => $entry['number']],
            $entry['pages']
        ))->values();

        $index = $flat->search(fn (array $item) => $item['page']->id === $page->id);

        if ($index === false) {
            return null;
        }

        return [
            'chapter_number' => $flat[$index]['chapter_number'],
            'number' => $flat[$index]['number'],
            'previous' => $flat[$index - 1] ?? null,
            'next' => $flat[$index + 1] ?? null,
        ];
    }

    /**
     * The page's blocks this reader may see.
     */
    public function visibleBlocks(GuideReader $reader, mixed $blocks): array
    {
        if (! is_array($blocks)) {
            return [];
        }

        $visible = array_filter(
            $blocks,
            fn ($block) => is_array($block) && is_string($block['type'] ?? null) && $reader->canSee($block['visible_to'] ?? null)
        );

        return array_values(array_map(fn (array $block) => $this->visibleMarkers($reader, $block), $visible));
    }

    /**
     * Drops the picture points this reader may not see, in a picture block and
     * in pictures on steps.
     */
    private function visibleMarkers(GuideReader $reader, array $block): array
    {
        $keep = fn (mixed $markers) => array_values(array_filter(
            is_array($markers) ? $markers : [],
            fn ($marker) => is_array($marker) && $reader->canSee($marker['visible_to'] ?? null)
        ));

        if (isset($block['data']['markers'])) {
            $block['data']['markers'] = $keep($block['data']['markers']);
        }

        if (is_array($block['data']['items'] ?? null)) {
            foreach ($block['data']['items'] as $i => $item) {
                if (is_array($item) && isset($item['markers'])) {
                    $block['data']['items'][$i]['markers'] = $keep($item['markers']);
                }
            }
        }

        return $block;
    }

    /**
     * Section headings for "On this page".
     *
     * @return array<int,array{id:string,text:string}>
     */
    public function outline(array $blocks): array
    {
        $outline = [];

        foreach ($blocks as $block) {
            $text = trim((string) data_get($block, 'data.text', ''));

            if (($block['type'] ?? null) === 'heading' && (int) data_get($block, 'data.level', 2) === 2 && $text !== '') {
                $outline[] = ['id' => $this->anchor($block), 'text' => $text];
            }
        }

        return $outline;
    }

    public function anchor(array $block): string
    {
        return 'section-'.Str::slug((string) ($block['id'] ?? substr(md5(json_encode($block)), 0, 8)));
    }

    /**
     * Published pages matching the search term that the reader may open, each
     * with a snippet taken only from the blocks they may see.
     *
     * @return Collection<int,array{page:GuidePage,chapter:GuideChapter,snippet:array{before:string,match:string,after:string}|null}>
     */
    public function search(GuideReader $reader, string $term): Collection
    {
        $term = trim($term);

        if (mb_strlen($term) < 2) {
            return collect();
        }

        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($term)).'%';

        return GuidePage::published()
            ->whereHas('chapter', fn ($q) => $q->active())
            ->when(! $reader->canOpenGuide, fn ($q) => $q->where('is_public', true))
            ->where(fn ($q) => $q
                ->whereRaw("LOWER(title) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(COALESCE(summary, '')) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(COALESCE(search_text, '')) LIKE ? ESCAPE '!'", [$like]))
            ->with('chapter')
            ->orderBy('title')
            ->limit(self::SEARCH_LIMIT * 3)
            ->get()
            ->filter(fn (GuidePage $page) => $reader->canSeePage($page->is_public, $page->visible_to))
            ->take(self::SEARCH_LIMIT)
            ->map(fn (GuidePage $page) => [
                'page' => $page,
                'chapter' => $page->chapter,
                'snippet' => $this->snippet($this->content->plainText($this->visibleBlocks($reader, $page->blocks)), $term),
            ])
            ->values();
    }

    /**
     * Pictures a visitor who is not logged in may load: those shown on public
     * pages in the parts meant for everyone.
     *
     * @return array<int,string>
     */
    public function publicMediaKeys(): array
    {
        if (! GuideReader::publicPagesOn()) {
            return [];
        }

        $visitor = GuideReader::guest();

        return GuidePage::published()
            ->where('is_public', true)
            ->whereHas('chapter', fn ($q) => $q->active())
            ->get(['id', 'blocks'])
            ->flatMap(fn (GuidePage $page) => GuideMediaService::keysIn($this->visibleBlocks($visitor, $page->blocks)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array{before:string,match:string,after:string}|null
     */
    private function snippet(string $text, string $term): ?array
    {
        $at = mb_stripos($text, $term);

        if ($at === false) {
            return null;
        }

        $start = max(0, $at - self::SNIPPET_BEFORE);
        $end = min(mb_strlen($text), $at + mb_strlen($term) + self::SNIPPET_AFTER);

        return [
            'before' => ($start > 0 ? '...' : '').mb_substr($text, $start, $at - $start),
            'match' => mb_substr($text, $at, mb_strlen($term)),
            'after' => mb_substr($text, $at + mb_strlen($term), $end - $at - mb_strlen($term)).($end < mb_strlen($text) ? '...' : ''),
        ];
    }
}

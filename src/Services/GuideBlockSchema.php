<?php

namespace Cheezious\Guide\Services;

use Cheezious\Guide\Models\GuideMedia;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Checks and cleans guide content before it is saved.
 *
 * Only known block types, fields, rich-text nodes and marks are kept, with
 * length limits. Unknown permissions and roles are refused, never dropped, so
 * a restricted block can never become visible to more people by accident.
 */
class GuideBlockSchema
{
    public const TYPES = ['heading', 'text', 'steps', 'callout', 'expandable', 'screen_link', 'divider', 'image'];

    public const MAX_BLOCKS = 200;

    public const MAX_STEPS = 30;

    public const MAX_MARKERS = 20;

    private const MAX_DEPTH = 8;

    private const MAX_TEXT = 20000;

    private const NODES = ['doc', 'paragraph', 'text', 'bulletList', 'orderedList', 'listItem', 'hardBreak'];

    /** @var array<string,bool>|null */
    private ?array $permissions = null;

    /** @var array<int,bool>|null */
    private ?array $roles = null;

    /**
     * A clean draft: title, summary, who can read it, and blocks. A public
     * page is for everyone, so it carries no reader limits of its own.
     *
     * @throws ValidationException
     */
    public function draft(array $input): array
    {
        $title = trim((string) ($input['title'] ?? ''));

        if (mb_strlen($title) > 150) {
            $this->fail('title', 'The page title can be at most 150 characters.');
        }

        $summary = trim((string) ($input['summary'] ?? ''));

        if (mb_strlen($summary) > 255) {
            $this->fail('summary', 'The summary can be at most 255 characters.');
        }

        $blocks = $input['blocks'] ?? [];

        if (! is_array($blocks) || count($blocks) > self::MAX_BLOCKS) {
            $this->fail('blocks', 'A page can hold at most '.self::MAX_BLOCKS.' blocks.');
        }

        $isPublic = filter_var($input['is_public'] ?? false, FILTER_VALIDATE_BOOL);

        return [
            'title' => $title,
            'summary' => $summary === '' ? null : $summary,
            'visible_to' => $isPublic ? null : $this->visibleTo($input['visible_to'] ?? null, 'visible_to'),
            'is_public' => $isPublic,
            'blocks' => array_values(array_map(fn ($block, $i) => $this->block($block, $i), $blocks, array_keys($blocks))),
        ];
    }

    private function block(mixed $block, int $index): array
    {
        if (! is_array($block) || ! in_array($block['type'] ?? null, self::TYPES, true)) {
            $this->fail('blocks', 'Block '.($index + 1).' is not a known kind of block.');
        }

        $data = is_array($block['data'] ?? null) ? $block['data'] : [];
        $type = $block['type'];

        $clean = match ($type) {
            'heading' => ['text' => $this->line($data['text'] ?? '', 200), 'level' => (int) ($data['level'] ?? 2) === 3 ? 3 : 2],
            'text' => ['doc' => $this->doc($data['doc'] ?? null)],
            'steps' => ['items' => $this->steps($data['items'] ?? [], $index)],
            'callout' => [
                'tone' => in_array($data['tone'] ?? null, ['tip', 'note', 'warning'], true) ? $data['tone'] : 'note',
                'title' => $this->line($data['title'] ?? '', 120),
                'doc' => $this->doc($data['doc'] ?? null),
            ],
            'expandable' => ['title' => $this->line($data['title'] ?? '', 200), 'doc' => $this->doc($data['doc'] ?? null)],
            'screen_link' => $this->screenLink($data, $index),
            'image' => [
                'media' => $media = $this->media($data['media'] ?? null, $index),
                'alt' => $this->line($data['alt'] ?? '', 300),
                'caption' => $this->line($data['caption'] ?? '', 300),
                'markers' => $media ? $this->markers($data['markers'] ?? [], $index) : [],
            ],
            'divider' => [],
        };

        return [
            'id' => $this->id($block['id'] ?? null),
            'type' => $type,
            'visible_to' => $this->visibleTo($block['visible_to'] ?? null, 'blocks'),
            'data' => $clean,
        ];
    }

    private function steps(mixed $items, int $index): array
    {
        if (! is_array($items) || count($items) > self::MAX_STEPS) {
            $this->fail('blocks', 'Block '.($index + 1).' can hold at most '.self::MAX_STEPS.' steps.');
        }

        return array_values(array_map(function ($item) use ($index) {
            $item = is_array($item) ? $item : [];
            $media = empty($item['media']) ? null : $this->media($item['media'], $index);

            return [
                'id' => $this->id($item['id'] ?? null),
                'title' => $this->line($item['title'] ?? '', 200),
                'doc' => $this->doc($item['doc'] ?? null),
                'media' => $media,
                'markers' => $media ? $this->markers($item['markers'] ?? [], $index) : [],
            ];
        }, $items));
    }

    /**
     * Numbered points and boxes on a picture. Positions are percentages of
     * the picture, so they stay in place at any size. A marker with a width
     * and height is a box around an area; otherwise it is a point.
     */
    private function markers(mixed $markers, int $index): array
    {
        if (! is_array($markers) || count($markers) > self::MAX_MARKERS) {
            $this->fail('blocks', 'A picture in block '.($index + 1).' can hold at most '.self::MAX_MARKERS.' points.');
        }

        return array_values(array_map(function ($marker) {
            $marker = is_array($marker) ? $marker : [];
            $x = $this->percent($marker['x'] ?? null);
            $y = $this->percent($marker['y'] ?? null);
            $w = min($this->percent($marker['w'] ?? null), 100 - $x);
            $h = min($this->percent($marker['h'] ?? null), 100 - $y);
            $area = $w >= 1 && $h >= 1;

            return [
                'id' => $this->id($marker['id'] ?? null),
                'x' => $x,
                'y' => $y,
                'w' => $area ? round($w, 2) : 0,
                'h' => $area ? round($h, 2) : 0,
                'title' => $this->line($marker['title'] ?? '', 120),
                'text' => $this->line($marker['text'] ?? '', 600),
                'visible_to' => $this->visibleTo($marker['visible_to'] ?? null, 'blocks'),
            ];
        }, $markers));
    }

    private function percent(mixed $value): float
    {
        return is_numeric($value) ? round(max(0, min(100, (float) $value)), 2) : 0.0;
    }

    private function screenLink(array $data, int $index): array
    {
        $route = $data['route'] ?? null;

        if ($route !== null && $route !== '' && ! array_key_exists($route, config('guide.screens', []))) {
            $this->fail('blocks', 'Block '.($index + 1).' links to a screen the guide does not know.');
        }

        return ['route' => $route ?: null, 'label' => $this->line($data['label'] ?? '', 80)];
    }

    private function media(mixed $key, int $index): ?string
    {
        if ($key === null || $key === '') {
            return null;
        }

        if (! is_string($key) || ! GuideMedia::where('key', $key)->exists()) {
            $this->fail('blocks', 'Block '.($index + 1).' uses a picture that no longer exists.');
        }

        return $key;
    }

    private function visibleTo(mixed $names, string $field): ?array
    {
        if ($names === null || $names === []) {
            return null;
        }

        if (! is_array($names) || count($names) > 50) {
            $this->fail($field, 'Choose who can see this from the list.');
        }

        $permission = config('permission.models.permission', Permission::class);
        $role = config('permission.models.role', Role::class);
        $this->permissions ??= $permission::query()->pluck('name')->flip()->map(fn () => true)->all();
        $this->roles ??= $role::query()->pluck('id')->flip()->map(fn () => true)->all();
        $names = array_values(array_unique(array_filter($names, 'is_string')));

        foreach ($names as $name) {
            if ($name === GuideReader::MEMBERS) {
                continue;
            }

            if (str_starts_with($name, GuideReader::ROLE_PREFIX)) {
                $id = substr($name, strlen(GuideReader::ROLE_PREFIX));

                if (! ctype_digit($id) || ! isset($this->roles[(int) $id])) {
                    $this->fail($field, 'A role you chose does not exist any more. Choose who can see this again.');
                }

                continue;
            }

            if (! isset($this->permissions[$name])) {
                $this->fail($field, "The permission \"{$name}\" does not exist any more. Choose who can see this again.");
            }
        }

        return $names ?: null;
    }

    private function doc(mixed $doc): array
    {
        $budget = self::MAX_TEXT;
        $content = is_array($doc) ? $this->nodes($doc['content'] ?? [], 1, $budget) : [];

        return ['type' => 'doc', 'content' => $content ?: [['type' => 'paragraph']]];
    }

    private function nodes(mixed $nodes, int $depth, int &$budget): array
    {
        if (! is_array($nodes) || $depth > self::MAX_DEPTH) {
            return [];
        }

        $clean = [];

        foreach ($nodes as $node) {
            $type = is_array($node) ? ($node['type'] ?? null) : null;

            if (! in_array($type, self::NODES, true) || $type === 'doc') {
                continue;
            }

            if ($type === 'text') {
                $text = mb_substr(is_string($node['text'] ?? null) ? $node['text'] : '', 0, max(0, $budget));
                $budget -= mb_strlen($text);

                if ($text !== '') {
                    $marks = $this->marks($node['marks'] ?? []);
                    $clean[] = ['type' => 'text', 'text' => $text] + ($marks ? ['marks' => $marks] : []);
                }

                continue;
            }

            $item = ['type' => $type];
            $children = $this->nodes($node['content'] ?? [], $depth + 1, $budget);

            if ($children) {
                $item['content'] = $children;
            }

            $clean[] = $item;
        }

        return $clean;
    }

    private function marks(mixed $marks): array
    {
        $clean = [];

        foreach (is_array($marks) ? $marks : [] as $mark) {
            $type = is_array($mark) ? ($mark['type'] ?? null) : null;

            if ($type === 'bold' || $type === 'italic') {
                $clean[] = ['type' => $type];
            } elseif ($type === 'link' && is_string($mark['attrs']['href'] ?? null)) {
                $clean[] = ['type' => 'link', 'attrs' => ['href' => mb_substr(trim($mark['attrs']['href']), 0, 2000)]];
            }
        }

        return $clean;
    }

    private function line(mixed $value, int $max): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', is_string($value) ? $value : '')), 0, $max);
    }

    private function id(mixed $id): string
    {
        return is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $id) ? $id : Str::lower(Str::random(10));
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}

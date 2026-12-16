<?php

namespace Cheezious\Guide\Services;

use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Models\GuidePageRevision;
use Cheezious\Guide\Support\Access;
use Cheezious\Guide\Support\ActivityLog;
use Cheezious\Guide\Support\Permissions;
use Illuminate\Contracts\Auth\Authenticatable as User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writing the guide: chapters, pages, drafts, publishing and order.
 */
class GuideEditorService
{
    public function __construct(
        private readonly GuideBlockSchema $schema,
        private readonly GuideContentRenderer $content,
        private readonly ActivityLog $log,
        private readonly Permissions $permissions,
    ) {}

    public function createChapter(array $data, User $editor): GuideChapter
    {
        $chapter = GuideChapter::create([
            'title' => $data['title'],
            'slug' => $this->uniqueSlug($data['title'], fn ($slug) => GuideChapter::where('slug', $slug)->exists()),
            'description' => $data['description'] ?? null,
            'sort_order' => (int) GuideChapter::max('sort_order') + 1,
            'is_active' => true,
            'created_by' => $editor->getAuthIdentifier(),
        ]);

        $this->log->record('guide_chapter_created', $chapter, $this->who($editor)." added guide chapter {$chapter->title}", ['title' => $chapter->title]);

        return $chapter;
    }

    public function updateChapter(GuideChapter $chapter, array $data, User $editor): GuideChapter
    {
        $old = ['title' => $chapter->title, 'description' => $chapter->description];
        $chapter->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
        ]);

        $this->log->record('guide_chapter_updated', $chapter, $this->who($editor)." changed guide chapter {$chapter->title}", ['title' => $chapter->title, 'description' => $chapter->description], $old);

        return $chapter;
    }

    public function toggleChapter(GuideChapter $chapter, User $editor): GuideChapter
    {
        $chapter->update(['is_active' => ! $chapter->is_active]);
        $verb = $chapter->is_active ? 'showed' : 'hid';
        $this->log->record($chapter->is_active ? 'guide_chapter_shown' : 'guide_chapter_hidden', $chapter, $this->who($editor)." {$verb} guide chapter {$chapter->title}");

        return $chapter;
    }

    /**
     * Chapters are only deleted when empty, so no page is lost by accident.
     *
     * @throws ValidationException
     */
    public function deleteChapter(GuideChapter $chapter, User $editor): void
    {
        if ($chapter->pages()->exists()) {
            throw ValidationException::withMessages(['chapter' => 'Move or delete the pages in this chapter first.']);
        }

        $chapter->delete();
        $this->log->record('guide_chapter_deleted', $chapter, $this->who($editor)." deleted guide chapter {$chapter->title}");
    }

    public function deletePage(GuidePage $page, User $editor): void
    {
        $page->delete();
        $this->log->record('guide_page_deleted', $page, $this->who($editor)." deleted guide page {$page->title}");
    }

    public function createPage(GuideChapter $chapter, string $title, User $editor): GuidePage
    {
        $page = GuidePage::create([
            'guide_chapter_id' => $chapter->id,
            'title' => $title,
            'slug' => $this->uniqueSlug($title, fn ($slug) => GuidePage::where('guide_chapter_id', $chapter->id)->where('slug', $slug)->exists()),
            'status' => GuidePage::STATUS_DRAFT,
            'sort_order' => (int) GuidePage::where('guide_chapter_id', $chapter->id)->max('sort_order') + 1,
            'draft' => ['title' => $title, 'summary' => null, 'visible_to' => null, 'is_public' => false, 'blocks' => []],
            'draft_updated_at' => now(),
            'draft_updated_by' => $editor->getAuthIdentifier(),
            'created_by' => $editor->getAuthIdentifier(),
            'updated_by' => $editor->getAuthIdentifier(),
        ]);

        $this->log->record('guide_page_created', $page, $this->who($editor)." added guide page {$page->title}", ['title' => $page->title]);

        return $page;
    }

    /**
     * The version being edited: the saved draft, or the published page.
     */
    public function draftOf(GuidePage $page): array
    {
        return $page->draft === null ? $this->publishedVersion($page) : $page->draft + ['is_public' => (bool) $page->is_public];
    }

    private function publishedVersion(GuidePage $page): array
    {
        return [
            'title' => $page->title,
            'summary' => $page->summary,
            'visible_to' => $page->visible_to,
            'is_public' => (bool) $page->is_public,
            'blocks' => $page->blocks ?? [],
        ];
    }

    /**
     * Publishing clears the draft, so any draft means changes readers have not seen.
     */
    public function hasUnpublishedChanges(GuidePage $page): bool
    {
        return $page->status !== GuidePage::STATUS_PUBLISHED || $page->draft !== null;
    }

    /**
     * Saves the draft and tells whether readers see something different. A
     * draft that matches the published page again (for example after undoing
     * an edit) is dropped, so the page does not claim unpublished changes.
     *
     * @throws ValidationException
     */
    public function saveDraft(GuidePage $page, array $input, User $editor): bool
    {
        $draft = $this->schema->draft($input);
        $unchanged = $page->status === GuidePage::STATUS_PUBLISHED && $draft == $this->publishedVersion($page);

        $page->update([
            'draft' => $unchanged ? null : $draft,
            'draft_updated_at' => now(),
            'draft_updated_by' => $editor->getAuthIdentifier(),
        ]);

        return $this->hasUnpublishedChanges($page);
    }

    /**
     * Readers see the draft from now on. Each publish is kept as a revision;
     * only the latest ones (config guide.revisions_kept) are kept.
     *
     * @throws ValidationException
     */
    public function publish(GuidePage $page, User $editor): GuidePage
    {
        $draft = $this->schema->draft($this->draftOf($page));

        if ($draft['title'] === '') {
            throw ValidationException::withMessages(['title' => 'Give the page a title before publishing.']);
        }

        DB::transaction(function () use ($page, $draft, $editor) {
            $page->update([
                'title' => $draft['title'],
                'summary' => $draft['summary'],
                'visible_to' => $draft['visible_to'],
                'is_public' => $draft['is_public'],
                'blocks' => $draft['blocks'],
                'search_text' => $this->content->plainText($draft['blocks']),
                'status' => GuidePage::STATUS_PUBLISHED,
                'published_at' => now(),
                'draft' => null,
                'updated_by' => $editor->getAuthIdentifier(),
            ]);

            GuidePageRevision::create([
                'guide_page_id' => $page->id,
                'title' => $draft['title'],
                'summary' => $draft['summary'],
                'visible_to' => $draft['visible_to'],
                'is_public' => $draft['is_public'],
                'blocks' => $draft['blocks'],
                'published_by' => $editor->getAuthIdentifier(),
            ]);

            $older = GuidePageRevision::where('guide_page_id', $page->id)->orderByDesc('id')->pluck('id')
                ->slice(max(1, (int) config('guide.revisions_kept', 20)));

            if ($older->isNotEmpty()) {
                GuidePageRevision::whereIn('id', $older)->delete();
            }
        });

        $this->log->record('guide_page_published', $page, $this->who($editor)." published guide page {$page->title}", ['title' => $page->title]);

        return $page;
    }

    /**
     * Takes the page away from readers; its content stays for editing.
     */
    public function unpublish(GuidePage $page, User $editor): GuidePage
    {
        $page->update([
            'draft' => $this->draftOf($page),
            'status' => GuidePage::STATUS_DRAFT,
            'updated_by' => $editor->getAuthIdentifier(),
        ]);

        $this->log->record('guide_page_unpublished', $page, $this->who($editor)." hid guide page {$page->title}", ['title' => $page->title]);

        return $page;
    }

    public function restore(GuidePage $page, GuidePageRevision $revision, User $editor): GuidePage
    {
        $page->update([
            'draft' => [
                'title' => $revision->title,
                'summary' => $revision->summary,
                'visible_to' => $revision->visible_to,
                'is_public' => (bool) $revision->is_public,
                'blocks' => $revision->blocks ?? [],
            ],
            'draft_updated_at' => now(),
            'draft_updated_by' => $editor->getAuthIdentifier(),
        ]);

        $this->log->record('guide_page_restored', $page, $this->who($editor)." put an older version of guide page {$page->title} back in the draft");

        return $page;
    }

    /**
     * Saves the order of chapters and their pages, including pages moved to
     * another chapter.
     *
     * @param  array<int,array{id:int,pages:array<int,int>}>  $chapters
     */
    public function reorder(array $chapters): void
    {
        DB::transaction(function () use ($chapters) {
            foreach (array_values($chapters) as $position => $entry) {
                $chapter = GuideChapter::findOrFail((int) $entry['id']);
                $chapter->update(['sort_order' => $position + 1]);

                foreach (array_values($entry['pages'] ?? []) as $pagePosition => $pageId) {
                    $page = GuidePage::findOrFail((int) $pageId);

                    if ($page->guide_chapter_id !== $chapter->id) {
                        $page->slug = $this->uniqueSlug($page->slug, fn ($slug) => GuidePage::where('guide_chapter_id', $chapter->id)->where('slug', $slug)->exists());
                    }

                    $page->guide_chapter_id = $chapter->id;
                    $page->sort_order = $pagePosition + 1;
                    $page->save();
                }
            }
        });
    }

    /**
     * Permissions grouped like the app's Roles screen, for "Who can see this".
     */
    public function permissionCatalog(): array
    {
        return $this->permissions->catalog();
    }

    /**
     * Roles for "Who can see this", as the tokens content stores.
     *
     * @return array<int,array{token:string,name:string}>
     */
    public function roleCatalog(): array
    {
        $role = config('permission.models.role');

        if (! is_string($role) || ! class_exists($role)) {
            return [];
        }

        return $role::orderBy('name')->get(['id', 'name'])
            ->map(fn ($r) => ['token' => GuideReader::ROLE_PREFIX.$r->id, 'name' => $r->name])
            ->all();
    }

    /** Chapter addresses that would clash with the guide's own pages. */
    private const RESERVED_SLUGS = ['manage', 'media', 'search', 'assets'];

    private function who(User $user): string
    {
        return Access::nameOf($user);
    }

    private function uniqueSlug(string $text, callable $taken): string
    {
        $base = Str::slug($text) ?: 'page';
        $slug = $base;

        for ($i = 2; in_array($slug, self::RESERVED_SLUGS, true) || $taken($slug); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}

<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Http\Controllers\Concerns\AuthorizesGuide;
use Cheezious\Guide\Http\Requests\GuideDraftRequest;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Models\GuidePageRevision;
use Cheezious\Guide\Services\GuideEditorService;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Services\GuideService;
use Cheezious\Guide\Support\Access;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class GuidePageEditorController extends Controller
{
    use AuthorizesGuide;

    public function __construct(
        private readonly GuideEditorService $editor,
        private readonly GuideService $guide,
        private readonly GuideMediaService $media,
    ) {}

    public function edit(GuidePage $page)
    {
        $this->authorizePermission('update_guide');

        $page->load('chapter');
        $draft = $this->editor->draftOf($page);

        return view('guide::manage.edit', [
            'page' => $page,
            'state' => [
                'draft' => $draft,
                'status' => $page->status,
                'unpublished' => $this->editor->hasUnpublishedChanges($page),
                'readerUrl' => $page->status === GuidePage::STATUS_PUBLISHED && $page->chapter?->is_active
                    ? route('guide.show', [$page->chapter->slug, $page->slug]) : null,
                'media' => $this->media->lookup($draft['blocks'] ?? []),
                'screens' => collect(config('guide.screens'))->map(fn ($label, $route) => ['route' => $route, 'label' => $label])->values(),
                'permissions' => $this->editor->permissionCatalog(),
                'roles' => $this->editor->roleCatalog(),
                'revisionsKept' => (int) config('guide.revisions_kept', 20),
                'maxKb' => GuideMediaService::maxKb(),
                'csrf' => csrf_token(),
                'can' => [
                    'publish' => app(Access::class)->allows(request()->user(), 'change_guide_status'),
                ],
                'urls' => [
                    'draft' => route('guide.pages.draft', $page),
                    'publish' => route('guide.pages.publish', $page),
                    'unpublish' => route('guide.pages.unpublish', $page),
                    'revisions' => route('guide.pages.revisions', $page),
                    'media' => route('guide.media.store'),
                ],
            ],
            'roles' => is_string($roleModel = config('permission.models.role')) && class_exists($roleModel) ? $roleModel::orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }

    public function saveDraft(GuideDraftRequest $request, GuidePage $page): JsonResponse
    {
        $this->authorizePermission('update_guide');

        $unpublished = $this->editor->saveDraft($page, $request->draftInput(), $request->user());

        return response()->json(['saved_at' => $page->draft_updated_at->toIso8601String(), 'unpublished' => $unpublished]);
    }

    public function publish(Request $request, GuidePage $page): JsonResponse
    {
        $this->authorizePermission('change_guide_status');

        $this->editor->publish($page, $request->user());
        $page->load('chapter');

        return response()->json([
            'message' => 'Published. Readers see this version now.',
            'status' => $page->status,
            'readerUrl' => $page->chapter?->is_active ? route('guide.show', [$page->chapter->slug, $page->slug]) : null,
        ]);
    }

    public function unpublish(Request $request, GuidePage $page): JsonResponse
    {
        $this->authorizePermission('change_guide_status');

        $this->editor->unpublish($page, $request->user());

        return response()->json(['message' => 'Hidden from readers. You can keep editing.', 'status' => $page->status]);
    }

    public function revisions(GuidePage $page): JsonResponse
    {
        $this->authorizePermission('update_guide');

        return response()->json($page->revisions()->with('publisher')->limit(50)->get()->map(fn (GuidePageRevision $revision) => [
            'id' => $revision->id,
            'title' => $revision->title,
            'published_at' => $revision->created_at->toIso8601String(),
            'published_by' => Access::nameOf($revision->publisher),
            'restore_url' => route('guide.pages.restore', [$page, $revision]),
        ]));
    }

    public function restore(Request $request, GuidePage $page, GuidePageRevision $revision): JsonResponse
    {
        $this->authorizePermission('update_guide');

        $this->editor->restore($page, $revision, $request->user());

        return response()->json(['message' => 'That version is now your draft. Publish it to show it to readers.']);
    }

    public function preview(Request $request, GuidePage $page)
    {
        $this->authorizePermission('update_guide');

        $visitor = $request->query('role') === 'visitor';
        $roleModel = config('permission.models.role');
        $role = ! $visitor && $request->filled('role') && is_string($roleModel) ? $roleModel::findOrFail((int) $request->query('role')) : null;
        $reader = match (true) {
            $visitor => GuideReader::guest(),
            $role !== null => GuideReader::forRole($role),
            default => GuideReader::forUser($request->user()),
        };
        $draft = $this->editor->draftOf($page);
        $page->load('chapter');

        $preview = (clone $page)->forceFill([
            'title' => $draft['title'] ?: 'Untitled page',
            'summary' => $draft['summary'] ?? null,
            'visible_to' => $draft['visible_to'] ?? null,
            'is_public' => (bool) ($draft['is_public'] ?? false),
        ]);

        $contents = $this->guide->contents($reader);
        $blocks = $this->guide->visibleBlocks($reader, $draft['blocks'] ?? []);

        return view('guide::show', [
            'contents' => $contents,
            'chapter' => $page->chapter,
            'page' => $preview,
            'place' => $this->guide->locate($contents, $page) ?? ['chapter_number' => '', 'number' => '', 'previous' => null, 'next' => null],
            'blocks' => $blocks,
            'outline' => $this->guide->outline($blocks),
            'media' => $this->media->lookup($blocks),
            'preview' => [
                'role' => $visitor ? 'a visitor who is not logged in' : $role?->name,
                'visitor' => $visitor,
                'hidden' => ! $reader->canSeePage((bool) ($draft['is_public'] ?? false), $draft['visible_to'] ?? null),
                'editUrl' => route('guide.pages.edit', $page),
            ],
        ]);
    }
}

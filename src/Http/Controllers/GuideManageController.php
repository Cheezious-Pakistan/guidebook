<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Http\Controllers\Concerns\AuthorizesGuide;
use Cheezious\Guide\Http\Requests\GuideChapterRequest;
use Cheezious\Guide\Http\Requests\GuideOrderRequest;
use Cheezious\Guide\Http\Requests\GuidePageRequest;
use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideEditorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;

class GuideManageController extends Controller
{
    use AuthorizesGuide;

    public const EDITOR_PERMISSIONS = ['create_guide', 'update_guide', 'delete_guide', 'change_guide_status'];

    public function __construct(private readonly GuideEditorService $editor) {}

    public function index()
    {
        $this->authorizeAnyPermission(self::EDITOR_PERMISSIONS);

        $chapters = GuideChapter::with(['pages' => fn ($q) => $q->select([
            'id', 'guide_chapter_id', 'title', 'slug', 'status', 'visible_to', 'is_public', 'sort_order', 'draft_updated_at', 'published_at', 'updated_at',
        ])->selectRaw('draft IS NOT NULL AS has_draft')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return view('guide::manage.index', ['chapters' => $chapters]);
    }

    public function storeChapter(GuideChapterRequest $request)
    {
        $this->authorizePermission('create_guide');

        $chapter = $this->editor->createChapter($request->validated(), $request->user());

        return redirect()->route('guide.manage')->with('guide_status', "Chapter \"{$chapter->title}\" added.");
    }

    public function updateChapter(GuideChapterRequest $request, GuideChapter $chapter)
    {
        $this->authorizePermission('update_guide');

        $this->editor->updateChapter($chapter, $request->validated(), $request->user());

        return redirect()->route('guide.manage')->with('guide_status', 'Chapter saved.');
    }

    public function destroyChapter(Request $request, GuideChapter $chapter)
    {
        $this->authorizePermission('delete_guide');

        try {
            $this->editor->deleteChapter($chapter, $request->user());
        } catch (ValidationException $e) {
            return redirect()->route('guide.manage')->with('guide_error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('guide.manage')->with('guide_status', 'Chapter deleted.');
    }

    public function toggleChapter(Request $request, GuideChapter $chapter)
    {
        $this->authorizePermission('change_guide_status');

        $this->editor->toggleChapter($chapter, $request->user());

        return redirect()->route('guide.manage')->with('guide_status', $chapter->is_active
            ? 'Chapter is visible to readers again.'
            : 'Chapter is hidden from readers.');
    }

    public function storePage(GuidePageRequest $request)
    {
        $this->authorizePermission('create_guide');

        $chapter = GuideChapter::findOrFail($request->validated('guide_chapter_id'));
        $page = $this->editor->createPage($chapter, $request->validated('title'), $request->user());

        return redirect()->route('guide.pages.edit', $page);
    }

    public function destroyPage(Request $request, GuidePage $page)
    {
        $this->authorizePermission('delete_guide');

        $this->editor->deletePage($page, $request->user());

        return redirect()->route('guide.manage')->with('guide_status', "Page \"{$page->title}\" deleted.");
    }

    public function reorder(GuideOrderRequest $request): JsonResponse
    {
        $this->authorizePermission('update_guide');

        $this->editor->reorder($request->validated('chapters'));

        return response()->json(['message' => 'Order saved.']);
    }
}

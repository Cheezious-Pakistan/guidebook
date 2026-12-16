<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Models\GuideChapter;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Services\GuideService;
use Cheezious\Guide\Support\Access;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Reading the guide. Public pages are open to visitors who are not logged
 * in; everything else needs the guide permission (view_guide).
 */
class GuideController extends Controller
{
    public function __construct(
        private readonly GuideService $guide,
        private readonly GuideMediaService $media,
    ) {}

    public function index(Request $request)
    {
        $reader = GuideReader::forUser($request->user());
        $contents = $this->guide->contents($reader);

        if (! $reader->canOpenGuide && $contents->isEmpty()) {
            return $this->denied($request);
        }

        return view('guide::index', ['contents' => $contents]);
    }

    /**
     * Pages are looked up here rather than by route binding, so a visitor
     * gets the same answer for a missing page as for a page they may not read.
     */
    public function show(Request $request, string $chapter, string $page)
    {
        $reader = GuideReader::forUser($request->user());
        $contents = $this->guide->contents($reader);
        $chapter = GuideChapter::where('slug', $chapter)->first();
        $page = $chapter ? GuidePage::where('guide_chapter_id', $chapter->id)->where('slug', $page)->first() : null;
        $place = $page ? $this->guide->locate($contents, $page) : null;

        if ($place === null) {
            abort_if($reader->canOpenGuide, 404);

            return $this->denied($request);
        }

        $blocks = $this->guide->visibleBlocks($reader, $page->blocks);

        return view('guide::show', [
            'contents' => $contents,
            'chapter' => $chapter,
            'page' => $page,
            'place' => $place,
            'blocks' => $blocks,
            'outline' => $this->guide->outline($blocks),
            'media' => $this->media->lookup($blocks),
        ]);
    }

    public function search(Request $request)
    {
        $reader = GuideReader::forUser($request->user());
        $contents = $this->guide->contents($reader);

        if (! $reader->canOpenGuide && $contents->isEmpty()) {
            return $this->denied($request);
        }

        $query = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        return view('guide::search', [
            'contents' => $contents,
            'query' => $query,
            'results' => $this->guide->search($reader, $query),
        ]);
    }

    /**
     * Visitors are asked to log in, without saying whether the page exists;
     * people who are logged in but may not open the guide are refused.
     */
    private function denied(Request $request)
    {
        if ($request->user() === null) {
            // The app's own handler sends visitors to its log in page (whatever it is called);
            // an app without one would fail doing that
            abort_unless(Access::guestsCanLogIn($request), 403, 'Log in to read the guide.');

            throw new AuthenticationException('Unauthenticated.', (array) config('guide.access.guard', 'web'));
        }

        abort(403, 'Unauthorized action.');
    }
}

<?php

namespace Cheezious\Guide\Http\Controllers;

use Cheezious\Guide\Http\Controllers\Concerns\AuthorizesGuide;
use Cheezious\Guide\Http\Requests\GuideMediaRequest;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Services\GuideMediaService;
use Cheezious\Guide\Services\GuideReader;
use Cheezious\Guide\Services\GuideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class GuideMediaController extends Controller
{
    use AuthorizesGuide;

    public function __construct(private readonly GuideMediaService $media) {}

    public function store(GuideMediaRequest $request): JsonResponse
    {
        $this->authorizeAnyPermission(['create_guide', 'update_guide']);

        $media = $this->media->store($request->file('file'), $request->user());

        return response()->json([
            'key' => $media->key,
            'url' => $this->media->url($media->key),
            'width' => $media->width,
            'height' => $media->height,
        ], 201);
    }

    /**
     * Guide readers can open any picture by its key; visitors and people
     * without the guide permission only the pictures on public pages.
     */
    public function show(Request $request, GuideMedia $media, GuideService $guide)
    {
        $reader = GuideReader::forUser($request->user());

        if (! $reader->canOpenGuide && ! in_array($media->key, $guide->publicMediaKeys(), true)) {
            abort($request->user() ? 403 : 404);
        }

        return $this->media->response($media);
    }
}

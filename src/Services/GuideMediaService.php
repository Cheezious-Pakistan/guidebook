<?php

namespace Cheezious\Guide\Services;

use Carbon\CarbonInterface;
use Cheezious\Guide\Models\GuideMedia;
use Cheezious\Guide\Models\GuidePage;
use Cheezious\Guide\Models\GuidePageRevision;
use Illuminate\Contracts\Auth\Authenticatable as User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pictures for the guide, kept under guide/ on the guide's disk (the app's
 * default disk unless the settings say otherwise). Each picture remembers the
 * disk it was saved on, so it keeps showing after the storage setting changes.
 */
class GuideMediaService
{
    private const IMAGE_TYPES = [
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_WEBP => 'image/webp',
        IMAGETYPE_GIF => 'image/gif',
    ];

    /**
     * @throws ValidationException
     */
    public function store(UploadedFile $file, User $uploader): GuideMedia
    {
        // Trust the file's content, not its name: it must really be an image.
        $info = @getimagesize($file->getRealPath());

        if ($info === false || ! isset(self::IMAGE_TYPES[$info[2]])) {
            throw ValidationException::withMessages(['file' => 'Choose a picture: PNG, JPG, WEBP or GIF.']);
        }

        $maxSide = (int) config('guide.media.max_side', 6000);

        if ($info[0] > $maxSide || $info[1] > $maxSide) {
            throw ValidationException::withMessages(['file' => "The picture is too large. Use one no wider or taller than {$maxSide} pixels."]);
        }

        $mime = self::IMAGE_TYPES[$info[2]];
        $extension = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime];
        $folder = trim((string) config('guide.storage.path', 'guide'), '/').'/'.now()->format('Y/m');
        $path = $file->storeAs($folder, Str::random(40).'.'.$extension, ['disk' => $this->diskName()]);

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The picture could not be saved. Please try again.']);
        }

        return GuideMedia::create([
            'key' => Str::lower((string) Str::ulid()),
            'path' => $path,
            'disk' => $this->diskName(),
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $mime,
            'size' => $file->getSize(),
            'width' => $info[0],
            'height' => $info[1],
            'uploaded_by' => $uploader->getAuthIdentifier(),
        ]);
    }

    public function response(GuideMedia $media): StreamedResponse
    {
        $disk = $this->diskFor($media);
        abort_unless($disk->exists($media->path), 404);

        return $disk->response($media->path, null, [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Disposition' => 'inline',
        ]);
    }

    /**
     * Address and size of every picture the blocks use, keyed by media key.
     *
     * @return array<string,array{url:string,width:int,height:int}>
     */
    public function lookup(array $blocks): array
    {
        return GuideMedia::whereIn('key', self::keysIn($blocks))->get()->mapWithKeys(fn (GuideMedia $media) => [
            $media->key => ['url' => $this->url($media->key), 'width' => $media->width, 'height' => $media->height],
        ])->all();
    }

    /**
     * Keys of the pictures used by the given blocks (Picture blocks and step pictures).
     *
     * @return array<int,string>
     */
    public static function keysIn(mixed $blocks): array
    {
        return collect(is_array($blocks) ? $blocks : [])->flatMap(fn ($block) => array_merge(
            [data_get($block, 'data.media')],
            collect(data_get($block, 'data.items', []))->pluck('media')->all()
        ))->filter(fn ($key) => is_string($key) && $key !== '')->unique()->values()->all();
    }

    /**
     * Deletes pictures that no page uses any more: not in a published page, a
     * draft (deleted pages included, as they can come back) or a kept version.
     * New uploads are left alone for a while, as their draft may not be saved yet.
     *
     * @return int how many pictures were (or, on a dry run, would be) deleted
     */
    public function prune(CarbonInterface $uploadedBefore, bool $dryRun = false): int
    {
        $used = [];

        GuidePage::withTrashed()->select(['id', 'blocks', 'draft'])->chunkById(100, function ($pages) use (&$used) {
            foreach ($pages as $page) {
                array_push($used, ...self::keysIn($page->blocks), ...self::keysIn($page->draft['blocks'] ?? []));
            }
        });

        GuidePageRevision::select(['id', 'blocks'])->chunkById(200, function ($revisions) use (&$used) {
            foreach ($revisions as $revision) {
                array_push($used, ...self::keysIn($revision->blocks));
            }
        });

        $unused = GuideMedia::where('created_at', '<', $uploadedBefore)->whereNotIn('key', array_unique($used))->get();

        if (! $dryRun) {
            foreach ($unused as $media) {
                $this->diskFor($media)->delete($media->path);
                $media->delete();
            }
        }

        return $unused->count();
    }

    public function url(?string $key): ?string
    {
        return $key ? route('guide.media', $key) : null;
    }

    /**
     * The disk pictures are kept on: the guide's own setting, or the app's default disk.
     */
    public function diskName(): string
    {
        return (string) (config('guide.storage.disk') ?: config('filesystems.default', 'local'));
    }

    public function disk(): Filesystem
    {
        return Storage::disk($this->diskName());
    }

    /** The disk a picture was saved on (pictures from before disks were noted use the current one). */
    public function diskFor(GuideMedia $media): Filesystem
    {
        return Storage::disk($media->disk ?: $this->diskName());
    }

    /**
     * How many pictures are on each disk.
     *
     * @return array<string,int>
     */
    public function countsByDisk(): array
    {
        $counts = [];

        foreach (GuideMedia::query()->selectRaw('disk, count(*) as total')->groupBy('disk')->get() as $row) {
            $disk = $row->disk ?: $this->diskName();
            $counts[$disk] = ($counts[$disk] ?? 0) + (int) $row->total;
        }

        return $counts;
    }
}

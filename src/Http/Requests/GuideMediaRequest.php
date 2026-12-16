<?php

namespace Cheezious\Guide\Http\Requests;

use Cheezious\Guide\Services\GuideMediaService;
use Illuminate\Foundation\Http\FormRequest;

class GuideMediaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', config('guide.media.mimes')),
                'max:'.GuideMediaService::maxKb(),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a picture to add.',
            'file.mimes' => 'Choose a picture: PNG, JPG, WEBP or GIF.',
            'file.max' => $tooBig = 'The picture is too big. Use one under '.self::size(GuideMediaService::maxKb()).'.',
            // PHP turned the file away before Laravel saw it (upload_max_filesize)
            'file.uploaded' => $tooBig,
        ];
    }

    public static function size(int $kb): string
    {
        return $kb >= 1024 ? round($kb / 1024, 1).' MB' : $kb.' KB';
    }
}

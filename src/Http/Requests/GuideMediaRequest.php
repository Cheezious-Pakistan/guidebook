<?php

namespace Cheezious\Guide\Http\Requests;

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
                'max:'.config('guide.media.max_kb'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'file.required' => 'Choose a picture to add.',
            'file.mimes' => 'Choose a picture: PNG, JPG, WEBP or GIF.',
            'file.max' => 'The picture is too big. Use one under '.round(config('guide.media.max_kb') / 1024).' MB.',
        ];
    }
}

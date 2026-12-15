<?php

namespace Cheezious\Guide\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuideOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'chapters' => ['required', 'array', 'max:200'],
            'chapters.*.id' => ['required', 'integer', 'distinct', 'exists:guide_chapters,id,deleted_at,NULL'],
            'chapters.*.pages' => ['present', 'array', 'max:500'],
            'chapters.*.pages.*' => ['integer', 'exists:guide_pages,id,deleted_at,NULL'],
        ];
    }
}

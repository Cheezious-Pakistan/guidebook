<?php

namespace Cheezious\Guide\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuidePageRequest extends FormRequest
{
    protected $errorBag = 'guide';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'guide_chapter_id' => ['required', 'integer', 'exists:guide_chapters,id,deleted_at,NULL'],
            'title' => ['required', 'string', 'max:150'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => $this->filled('title') ? trim(preg_replace('/\s+/', ' ', $this->title)) : $this->title,
        ]);
    }

    public function messages(): array
    {
        return [
            'guide_chapter_id.required' => 'Choose the chapter for the new page.',
            'guide_chapter_id.exists' => 'That chapter no longer exists.',
            'title.required' => 'Give the page a title.',
            'title.max' => 'The page title can be at most 150 characters.',
        ];
    }
}

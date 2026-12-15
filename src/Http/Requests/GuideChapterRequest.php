<?php

namespace Cheezious\Guide\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuideChapterRequest extends FormRequest
{
    protected $errorBag = 'guide';

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'title' => $this->filled('title') ? trim(preg_replace('/\s+/', ' ', $this->title)) : $this->title,
            'description' => $this->filled('description') ? trim(preg_replace('/\s+/', ' ', $this->description)) : null,
        ]);
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Give the chapter a name.',
            'title.max' => 'The chapter name can be at most 150 characters.',
            'description.max' => 'The description can be at most 255 characters.',
        ];
    }
}

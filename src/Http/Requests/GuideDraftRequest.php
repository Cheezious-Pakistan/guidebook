<?php

namespace Cheezious\Guide\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Basic shape of a page draft; GuideBlockSchema checks and cleans the content.
 *
 * The draft is read from the raw JSON body: apps usually trim strings and turn
 * empty ones into null for every request, which would remove the spaces
 * around bold or linked words in rich text.
 */
class GuideDraftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['present', 'nullable', 'string', 'max:150'],
            'summary' => ['nullable', 'string', 'max:255'],
            'visible_to' => ['nullable', 'array'],
            'is_public' => ['sometimes', 'boolean'],
            'blocks' => ['present', 'array'],
        ];
    }

    public function validationData(): array
    {
        return $this->draftInput();
    }

    /**
     * @return array{title:mixed,summary:mixed,visible_to:mixed,is_public:mixed,blocks:mixed}
     */
    public function draftInput(): array
    {
        $raw = $this->isJson() ? json_decode((string) $this->getContent(), true) : null;
        $data = is_array($raw) ? $raw : $this->all();

        return array_intersect_key($data, array_flip(['title', 'summary', 'visible_to', 'is_public', 'blocks']));
    }
}

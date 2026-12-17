<?php

declare(strict_types=1);

namespace App\Http\Requests\Susdat;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergeDuplicatesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'canonical_id' => [
                'required',
                'integer',
                Rule::exists('susdat_substances', 'id')->where('status', 'active'),
            ],
            'merge_reason' => ['required', 'string', 'max:500'],
            'duplicateChoice' => ['required', 'array', 'min:1', 'max:1000'],
            'duplicateChoice.*' => ['integer', 'distinct', 'different:canonical_id', 'exists:susdat_substances,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'canonical_id.exists' => 'The canonical substance must exist and be active; a merged or deprecated substance cannot be the merge target.',
            'duplicateChoice.required' => 'Select at least one duplicate to deprecate.',
            'duplicateChoice.*.different' => 'The active substance cannot be marked as deprecated.',
        ];
    }
}

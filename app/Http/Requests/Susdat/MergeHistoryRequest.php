<?php

declare(strict_types=1);

namespace App\Http\Requests\Susdat;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MergeHistoryRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the merge history page without filters.
     */
    protected $redirectRoute = 'duplicates.mergeHistory';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Treat empty filter fields as not sent.
     */
    protected function prepareForValidation(): void
    {
        $prepared = [];

        foreach (['date_from', 'date_to', 'merged_by'] as $field) {
            $value = $this->input($field);

            if ($value === '' || $value === null) {
                $prepared[$field] = null;
            }
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.date('Y-m-d')],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:'.date('Y-m-d'), 'after_or_equal:date_from'],
            'merged_by' => ['nullable', 'string', 'regex:/^[1-9][0-9]{0,9}$/', Rule::exists('users', 'id')],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date_from.date_format' => 'The date from must be a date in the format YYYY-MM-DD.',
            'date_to.date_format' => 'The date to must be a date in the format YYYY-MM-DD.',
            'date_to.after_or_equal' => 'The date to must be the same as or after the date from.',
            'merged_by.regex' => 'The merged by must be a valid user.',
            'merged_by.exists' => 'The selected merged by user does not exist.',
            'page.max' => 'Only the first '.LimitSearchPage::DEFAULT_MAX_PAGE.' pages can be browsed. Narrow the filter.',
        ];
    }
}

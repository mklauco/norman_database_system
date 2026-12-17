<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Parameters of the Lowest PNEC list JSON (`ecotox.lowestpnec.data`): the list's own page sizes and sort columns, the
 * data type (freshwater experimental or predicted) and three plain-text search fields. Bad input answers 422 with the reasons instead of a server error (W8).
 */
class LowestPnecDataRequest extends FormRequest
{
    public const PER_PAGE = [100, 200, 500, 1000, 2000];

    public const DEFAULT_PER_PAGE = 200;

    public const SORT_COLUMNS = [
        'sus_id', 'name', 'cas',
        'value_1', 'value_2', 'value_3', 'value_4', 'value_5', 'value_6', 'value_7',
        'value_8', 'value_9', 'value_10', 'value_11', 'value_12', 'value_13',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'per_page' => ['nullable', 'integer', 'in:'.implode(',', self::PER_PAGE)],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
            'sort' => ['nullable', 'string', 'in:'.implode(',', self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', 'in:asc,desc'],
            'exp_pred' => ['nullable', 'in:1,2'],
            'sus_id' => ['nullable', 'string', 'max:255'],
            'substance_name' => ['nullable', 'string', 'max:255'],
            'cas_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('direction'))) {
            $this->merge(['direction' => strtolower($this->input('direction'))]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(response()->json([
            'message' => 'Invalid parameters.',
            'errors' => $validator->errors(),
        ], 422));
    }
}

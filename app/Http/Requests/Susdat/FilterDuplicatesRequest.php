<?php

declare(strict_types=1);

namespace App\Http\Requests\Susdat;

use App\Http\Middleware\LimitSearchPage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterDuplicatesRequest extends FormRequest
{
    /**
     * Columns duplicates can be searched by.
     *
     * @var list<string>
     */
    public const PIVOT_COLUMNS = [
        'code',
        'name',
        'cas_number',
        'smiles',
        'stdinchikey',
        'dtxid',
        'pubchem_cid',
        'chemspider_id',
    ];

    /**
     * On failure the user is sent back to the duplicates page.
     */
    protected $redirectRoute = 'duplicates.index';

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
            'pivot_id' => ['required', 'string', Rule::in(self::PIVOT_COLUMNS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pivot_id.required' => 'Select a field to search for duplicates.',
            'pivot_id.in' => 'The selected field is not valid.',
            'page.max' => 'Only the first '.LimitSearchPage::DEFAULT_MAX_PAGE.' pages can be browsed.',
        ];
    }
}

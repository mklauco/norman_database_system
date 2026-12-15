<?php

declare(strict_types=1);

namespace App\Http\Requests\Empodat;

use Illuminate\Foundation\Http\FormRequest;

class SearchEmpodatRequest extends FormRequest
{
    /**
     * Multiselect fields: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'matrixSearch',
        'sourceSearch',
        'analyticalMethodSearch',
        'categoriesSearch',
        'typeDataSourcesSearch',
        'concentrationIndicatorSearch',
        'qualityAnalyticalMethodsSearch',
        'dataSourceLaboratorySearch',
        'dataSourceOrganisationSearch',
        'fileSearch',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'codsearch.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Decode JSON-encoded list fields; anything that does not decode to an array is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $decoded = [];

        foreach (self::LIST_FIELDS as $field) {
            $value = $this->input($field);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $json = json_decode($value, true);

            if (is_array($json)) {
                $decoded[$field] = $json;
            }
        }

        if ($decoded !== []) {
            $this->merge($decoded);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'substances' => ['nullable', 'array'],
            'substances.*' => ['integer'],
            'year_from' => ['nullable', 'integer'],
            'year_to' => ['nullable', 'integer'],
            'id_from' => ['nullable', 'integer'],
            'id_to' => ['nullable', 'integer'],
            'id_type' => ['nullable', 'string', 'max:50'],
            'displayOption' => ['nullable', 'integer', 'in:0,1'],
        ];

        foreach (self::LIST_FIELDS as $field) {
            $rules[$field] = ['nullable', 'array'];
            $rules[$field.'.*'] = ['integer'];
        }

        return $rules;
    }
}

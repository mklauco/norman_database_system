<?php

declare(strict_types=1);

namespace App\Http\Requests\Sars;

use App\Models\Sars\SarsMain;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchSarsRequest extends FormRequest
{
    /**
     * Multiselect fields: sent either as a JSON string (["Austria"]) or as field[] arrays, mapped to the SarsMain column they filter on.
     *
     * @var array<string, string>
     */
    public const LIST_FIELDS = [
        'countrySearch' => 'name_of_country',
        'matrixSearch' => 'sample_matrix',
        'laboratorySearch' => 'data_provider',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'sars.search.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Decode JSON-encoded list fields and drop empty ("" / null) entries; anything that does not decode to an array is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $prepared = [];

        foreach (array_keys(self::LIST_FIELDS) as $field) {
            $value = $this->input($field);

            if (is_string($value) && trim($value) !== '') {
                $json = json_decode($value, true);

                if (is_array($json)) {
                    $value = $json;
                }
            }

            if (is_array($value)) {
                $isList = array_is_list($value);
                $value = array_filter($value, static fn (mixed $item): bool => $item !== '' && $item !== null);
                $prepared[$field] = $isList ? array_values($value) : $value;
            }
        }

        if ($prepared !== []) {
            $this->merge($prepared);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $year = (int) date('Y');

        $yearFromRules = ['nullable', 'regex:/^[0-9]+$/', 'integer', 'between:1900,'.$year];

        if ($this->filled('year_to')) {
            $yearFromRules[] = 'lte:year_to';
        }

        $rules = [
            'year_from' => $yearFromRules,
            'year_to' => ['nullable', 'regex:/^[0-9]+$/', 'integer', 'between:1900,'.$year],
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ];

        foreach (self::LIST_FIELDS as $field => $column) {
            $rules[$field] = ['nullable', 'list'];
            $rules[$field.'.*'] = ['string', 'max:255', Rule::exists(SarsMain::class, $column)];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'countrySearch' => 'country',
            'countrySearch.*' => 'country',
            'matrixSearch' => 'sample matrix',
            'matrixSearch.*' => 'sample matrix',
            'laboratorySearch' => 'laboratory',
            'laboratorySearch.*' => 'laboratory',
            'year_from' => 'year from',
            'year_to' => 'year to',
            'displayOption' => 'display option',
            'query_log_id' => 'query log id',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'year_from.lte' => 'The year from must not be later than the year to.',
            'year_from.regex' => 'The year from must be a whole number.',
            'year_to.regex' => 'The year to must be a whole number.',
            'displayOption.regex' => 'The display option must be 0 or 1.',
            '*.list' => 'The :attribute filter is not a valid list of values.',
            '*.*.exists' => 'The selected :attribute is not available.',
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Bioassay;

use App\Models\Bioassay\MonitorXBioassayName;
use App\Models\Bioassay\MonitorXCountry;
use App\Models\Bioassay\MonitorXEndpoint;
use App\Models\Bioassay\MonitorXMainDeterminand;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchBioassayRequest extends FormRequest
{
    /**
     * Multiselect fields: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'bioassayNameSearch',
        'endpointSearch',
        'determinandSearch',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'bioassay.search.filter';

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

        foreach (self::LIST_FIELDS as $field) {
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

        $yearFromRules = ['nullable', 'regex:/^[1-9][0-9]{3}$/', 'integer', 'between:1900,'.$year];

        if ($this->filled('year_to')) {
            $yearFromRules[] = 'lte:year_to';
        }

        $rules = [
            'year_from' => $yearFromRules,
            'year_to' => ['nullable', 'regex:/^[1-9][0-9]{3}$/', 'integer', 'between:1900,'.$year],
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,8}$/'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ];

        $items = [
            'countrySearch' => Rule::exists(MonitorXCountry::class, 'id'),
            'bioassayNameSearch' => Rule::exists(MonitorXBioassayName::class, 'id'),
            'endpointSearch' => Rule::exists(MonitorXEndpoint::class, 'id'),
            'determinandSearch' => Rule::exists(MonitorXMainDeterminand::class, 'id'),
        ];

        foreach (self::LIST_FIELDS as $field) {
            $rules[$field] = ['nullable', 'list'];
            $rules[$field.'.*'] = ['regex:/^[1-9][0-9]{0,9}$/', $items[$field]];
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
            'bioassayNameSearch' => 'bioassay name',
            'bioassayNameSearch.*' => 'bioassay name',
            'endpointSearch' => 'endpoint name',
            'endpointSearch.*' => 'endpoint name',
            'determinandSearch' => 'main determinand name',
            'determinandSearch.*' => 'main determinand name',
            'year_from' => 'year from',
            'year_to' => 'year to',
            'displayOption' => 'display option',
            'query_log_id' => 'query log id',
        ];
    }
}

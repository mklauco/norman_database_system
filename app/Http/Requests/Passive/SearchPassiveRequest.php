<?php

declare(strict_types=1);

namespace App\Http\Requests\Passive;

use App\Models\Passive\PassiveDataCountry;
use App\Models\Passive\PassiveDataMatrix;
use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchPassiveRequest extends FormRequest
{
    /**
     * Multiselect fields: sent either as a JSON string (["DE","FR"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'matrixSearch',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'passive.search.filter';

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

        foreach ([...self::LIST_FIELDS, 'substances'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && trim($value) !== '' && $field !== 'substances') {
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

        return [
            'countrySearch' => ['nullable', 'list'],
            'countrySearch.*' => ['string', 'regex:/^[A-Za-z0-9]{1,10}$/', Rule::exists(PassiveDataCountry::class, 'abbreviation')],
            'matrixSearch' => ['nullable', 'list'],
            'matrixSearch.*' => ['regex:/^[1-9][0-9]{0,9}$/', Rule::exists(PassiveDataMatrix::class, 'id')],
            'substances' => ['nullable', 'list'],
            'substances.*' => ['regex:/^[1-9][0-9]{0,9}$/', Rule::exists(Substance::class, 'id')],
            'year_from' => $yearFromRules,
            'year_to' => ['nullable', 'regex:/^[0-9]+$/', 'integer', 'between:1900,'.$year],
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,18}$/'],
        ];
    }
}

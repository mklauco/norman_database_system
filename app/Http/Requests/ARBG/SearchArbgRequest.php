<?php

declare(strict_types=1);

namespace App\Http\Requests\ARBG;

use App\Models\ARBG\DataCountry;
use App\Models\ARBG\DataSampleMatrix;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Shared validation of the ARBG search forms (bacteria and gene): multiselect lists, year range, paging.
 */
abstract class SearchArbgRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Multiselect fields of the module: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @return list<string>
     */
    abstract protected function listFields(): array;

    /**
     * Item rules per list field (the options the filter form offers).
     *
     * @return array<string, array<int, mixed>>
     */
    abstract protected function itemRules(): array;

    /**
     * Decode JSON-encoded list fields and drop empty ("" / null) entries; anything that does not decode to an array is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $prepared = [];

        foreach ($this->listFields() as $field) {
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
     * @return array<int, mixed>
     */
    protected function idItemRules(Exists $rule): array
    {
        return ['regex:/^[1-9][0-9]{0,9}$/', $rule];
    }

    /**
     * Country abbreviations and matrix ids are common to both searches.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function commonItemRules(): array
    {
        return [
            'countrySearch' => ['string', 'max:10', Rule::exists(DataCountry::class, 'abbreviation')],
            'matrixSearch' => $this->idItemRules(Rule::exists(DataSampleMatrix::class, 'id')),
        ];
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
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,8}$/'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,18}$/'],
        ];

        $items = $this->itemRules();

        foreach ($this->listFields() as $field) {
            $rules[$field] = ['nullable', 'list'];
            $rules[$field.'.*'] = $items[$field];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [
            'countrySearch' => 'Country',
            'matrixSearch' => 'Matrix',
            'organisationSearch' => 'Organisation',
            'bacterialGroupSearch' => 'Group',
            'geneNameSearch' => 'Gene name',
        ];

        $attributes = [
            'year_from' => 'Year from',
            'year_to' => 'Year to',
            'displayOption' => 'Display option',
            'page' => 'Page',
            'query_log_id' => 'Query log id',
        ];

        foreach ($this->listFields() as $field) {
            $attributes[$field] = $names[$field];
            $attributes[$field.'.*'] = $names[$field];
        }

        return $attributes;
    }
}

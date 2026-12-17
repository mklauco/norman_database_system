<?php

declare(strict_types=1);

namespace App\Http\Requests\Hazards;

use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchHazardsDataRequest extends FormRequest
{
    /**
     * Most substances one search may take (same cap the controller applies).
     */
    public const MAX_SUBSTANCES = 50;

    /**
     * Multiselect fields: sent as field[] arrays (or as a JSON string).
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'substances',
        'dataDomainSearch',
        'referenceTypeSearch',
        'assessmentClassSearch',
        'normanParameterSearch',
        'specificParameterSearch',
        'testTypeSearch',
        'sourceRecordTypeSearch',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'hazards.data.search.filter';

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
        $rules = [
            'substances' => ['required', 'list', 'min:1', 'max:'.self::MAX_SUBSTANCES],
            'substances.*' => ['regex:/^[1-9][0-9]{0,9}$/', Rule::exists(Substance::class, 'id')],
            'testTypeSearch' => ['nullable', 'list', 'max:10'],
            'testTypeSearch.*' => [Rule::in(['2', '3', 2, 3])],
            'sourceRecordTypeSearch' => ['nullable', 'list', 'max:20'],
            'sourceRecordTypeSearch.*' => ['string', 'regex:/^[A-Za-z0-9_]{1,50}$/'],
            'displayLayout' => ['nullable', Rule::in(['detailed', 'summary'])],
        ];

        foreach (['dataDomainSearch', 'referenceTypeSearch', 'assessmentClassSearch', 'normanParameterSearch', 'specificParameterSearch'] as $field) {
            $rules[$field] = ['nullable', 'list', 'max:200'];
            $rules[$field.'.*'] = ['string', 'max:255'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'substances.required' => 'Please select at least one substance.',
            'substances.min' => 'Please select at least one substance.',
            'substances.max' => 'Please select at most '.self::MAX_SUBSTANCES.' substances.',
            'substances.*.regex' => 'The selected substance is not valid.',
            'substances.*.exists' => 'The selected substance was not found.',
            'displayLayout.in' => 'The results layout must be "detailed" or "summary".',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'substances' => 'substance',
            'substances.*' => 'substance',
            'dataDomainSearch' => 'data domain',
            'dataDomainSearch.*' => 'data domain',
            'referenceTypeSearch' => 'reference type',
            'referenceTypeSearch.*' => 'reference type',
            'assessmentClassSearch' => 'assessment class',
            'assessmentClassSearch.*' => 'assessment class',
            'normanParameterSearch' => 'NORMAN parameter',
            'normanParameterSearch.*' => 'NORMAN parameter',
            'specificParameterSearch' => 'specific parameter',
            'specificParameterSearch.*' => 'specific parameter',
            'testTypeSearch' => 'test type',
            'testTypeSearch.*' => 'test type',
            'sourceRecordTypeSearch' => 'source record type',
            'sourceRecordTypeSearch.*' => 'source record type',
            'displayLayout' => 'results layout',
        ];
    }
}

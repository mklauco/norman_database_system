<?php

declare(strict_types=1);

namespace App\Http\Requests\Hazards;

use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared base of the Hazards searches that take a substance and nothing else
 * (classification and derivation): exactly one existing SusDat substance id.
 */
abstract class SearchHazardsSubstanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Decode a JSON-encoded substance list and drop empty entries; anything that does not decode to an array is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $value = $this->input('substances');

        if (is_string($value) && trim($value) !== '') {
            $json = json_decode($value, true);

            if (is_array($json)) {
                $value = $json;
            }
        }

        if (is_array($value)) {
            $isList = array_is_list($value);
            $value = array_filter($value, static fn (mixed $item): bool => $item !== '' && $item !== null);
            $this->merge(['substances' => $isList ? array_values($value) : $value]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'substances' => ['required', 'list', 'min:1', 'max:1'],
            'substances.*' => ['regex:/^[1-9][0-9]{0,9}$/', Rule::exists(Substance::class, 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'substances.required' => 'Please select a substance.',
            'substances.min' => 'Please select a substance.',
            'substances.max' => 'Please select only one substance.',
            'substances.*.regex' => 'The selected substance is not valid.',
            'substances.*.exists' => 'The selected substance was not found.',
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
        ];
    }

    /**
     * The validated substance id.
     */
    public function substanceId(): int
    {
        return (int) $this->validated('substances.0');
    }
}

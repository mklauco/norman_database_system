<?php

declare(strict_types=1);

namespace App\Http\Requests\Factsheet;

use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchFactsheetRequest extends FormRequest
{
    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'factsheets.search.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * A single scalar substance id is wrapped into a list and empty ("" / null) entries are dropped; anything else is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        $value = $this->input('substances');

        if (is_string($value) && trim($value) !== '') {
            $value = [$value];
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
            'substances' => ['nullable', 'list'],
            'substances.*' => ['string', 'regex:/^[1-9][0-9]{0,9}$/', Rule::exists(Substance::class, 'id')],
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
}

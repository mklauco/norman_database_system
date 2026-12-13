<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * The substance list of the Ecotox search pages (Ecotox data, Quality Target, CRED). `substances` comes as an array of
 * `susdat_substances.id` or as a JSON array string; bad input (a non-number, a number too long for an id) sends the user
 * back to the filter page with the message of an empty search instead of a database error (W8).
 */
class EcotoxSubstanceSearchRequest extends FormRequest
{
    public const MESSAGE = 'Please select at least one substance to search.';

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
            'substances' => ['nullable', 'array', 'max:1000'],
            'substances.*' => ['regex:/^[0-9]{1,18}$/'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $substances = $this->input('substances');

        if (is_string($substances)) {
            $decoded = json_decode($substances, true);
            $substances = is_array($decoded) ? $decoded : [$substances];
        } elseif ($substances !== null && ! is_array($substances)) {
            $substances = [$substances];
        }

        if (is_array($substances)) {
            $substances = array_values(array_filter($substances, fn (mixed $id): bool => $id !== null && $id !== ''));
            $this->merge(['substances' => $substances]);
        }
    }

    protected function failedValidation(Validator $validator): void
    {
        $route = str_replace('.search.search', '.search.filter', (string) $this->route()?->getName());

        throw new HttpResponseException(redirect()->route($route)->with('info', self::MESSAGE));
    }
}

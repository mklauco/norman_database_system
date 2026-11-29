<?php

declare(strict_types=1);

namespace App\Http\Requests\Bioactivity;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class BioactivitySearchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'criteria' => ['nullable', 'in:AND,OR'],
            'batch' => ['nullable', 'string', 'max:1000000', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && count(array_filter(preg_split('/\r\n|\r|\n/', $value), fn (string $line): bool => trim($line) !== '')) > 10000) {
                    $fail('The batch must contain at most 10,000 identifiers.');
                }
            }],
            'compounds' => ['nullable', 'array', 'max:10000'],
            'compounds.*' => ['integer', 'min:1'],
            'endpoints' => ['nullable', 'array', 'max:100'],
            'endpoints.*' => ['integer', 'min:1'],
            'adverse_effects' => ['nullable', 'array', 'max:100'],
            'adverse_effects.*' => ['string', 'max:255'],
            'effect_types' => ['nullable', 'array', 'max:100'],
            'effect_types.*' => ['string', 'max:255'],
            'assays' => ['nullable', 'array', 'max:100'],
            'assays.*' => [function (string $attribute, mixed $value, Closure $fail): void {
                if ((! is_string($value) && ! is_int($value)) || strlen((string) $value) > 255 ||
                    (! ctype_digit((string) $value) && (! str_starts_with((string) $value, 'other:') || strlen((string) $value) <= 6))) {
                    $fail('The selected bioassay is invalid.');
                }
            }],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

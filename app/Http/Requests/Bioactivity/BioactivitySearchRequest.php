<?php

declare(strict_types=1);

namespace App\Http\Requests\Bioactivity;

use App\Http\Middleware\LimitSearchPage;
use Closure;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class BioactivitySearchRequest extends FormRequest
{
    protected $redirectRoute = 'bioactivity.search.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accepts the JSON arrays sent by the multiselect component and the `substances` field of the substance picker.
     */
    protected function prepareForValidation(): void
    {
        $merge = [];

        foreach (['endpoints', 'adverse_effects', 'effect_types', 'assays'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                if (trim($value) === '') {
                    $merge[$field] = [];

                    continue;
                }

                $decoded = json_decode($value, true);

                if (is_array($decoded)) {
                    $merge[$field] = array_values(array_filter($decoded, fn (mixed $item): bool => $item !== '' && $item !== null));
                }
            }
        }

        $substances = $this->input('substances');

        if (is_array($substances) && $substances !== []) {
            $compounds = $this->input('compounds', []);
            $merge['compounds'] = array_values(array_unique(array_merge(is_array($compounds) ? $compounds : [], $substances)));
        }

        $this->merge($merge);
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
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
        ];
    }

    /**
     * The results page accepts an empty search; an export without any criterion would dump the whole table.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->routeIs('bioactivity.search.export') || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $batch = trim((string) $this->input('batch', ''));

                if ($batch === '' && ! $this->filled('compounds') && ! $this->filled('endpoints') && ! $this->filled('adverse_effects') && ! $this->filled('effect_types') && ! $this->filled('assays')) {
                    $validator->errors()->add('search', 'Please select at least one search criterion.');
                }
            },
        ];
    }
}

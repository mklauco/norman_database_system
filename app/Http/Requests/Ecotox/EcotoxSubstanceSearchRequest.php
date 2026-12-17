<?php

declare(strict_types=1);

namespace App\Http\Requests\Ecotox;

use App\Http\Controllers\Ecotox\EcotoxController;
use App\Http\Controllers\Ecotox\EcotoxQualityController;
use App\Http\Middleware\LimitSearchPage;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Validation\Rule;

/**
 * The substance list of the Ecotox search pages (Ecotox data, Quality Target, CRED). `substances` comes as an array of
 * `susdat_substances.id` or as a JSON array string; bad input (a non-number, a number too long for an id) sends the user
 * back to the filter page with the error in the red box instead of a database error (W8). The Ecotox data and Quality
 * Target result pages also take the paging, sorting, search text (`q`), compartment `tab` and column `filter[...]` of
 * their own views; each is checked against what the view offers.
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
        $rules = [
            'substances' => ['nullable', 'array', 'max:1000'],
            'substances.*' => ['regex:/^[0-9]{1,18}$/', 'exists:susdat_substances,id'],
        ];

        $name = (string) $this->route()?->getName();

        if (str_starts_with($name, 'ecotox.data.')) {
            $rules += $this->resultRules(
                array_merge(['all'], array_keys(EcotoxController::RESULT_TABS)),
                array_merge(EcotoxController::SORT_COLUMNS, EcotoxController::EDITOR_SORT_COLUMNS)
            );
            $rules['filter'] = ['nullable', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                $known = array_keys(EcotoxController::FILTER_COLUMNS + EcotoxController::EDITOR_FILTER_COLUMNS);

                foreach (is_array($value) ? array_keys($value) : [] as $key) {
                    if (! in_array($key, $known, true)) {
                        $fail('The filter column "'.(is_string($key) ? mb_substr($key, 0, 50) : $key).'" is not known.');
                    }
                }
            }];

            foreach (EcotoxController::FILTER_COLUMNS + EcotoxController::EDITOR_FILTER_COLUMNS as $key => $label) {
                $rules['filter.'.$key] = $key === 'concentration_value'
                    ? ['nullable', 'numeric', 'max:1.7e308', 'min:-1.7e308']
                    : ['nullable', 'string', 'max:255'];
            }
        } elseif (str_starts_with($name, 'ecotox.quality.')) {
            $rules += $this->resultRules(
                array_keys(EcotoxQualityController::BLOCKS),
                array_values(array_diff(array_keys(EcotoxQualityController::COLUMNS), ['pdf']))
            );
        }

        return $rules;
    }

    /**
     * @param  list<string>  $tabs
     * @param  list<string>  $sortColumns
     * @return array<string, mixed>
     */
    private function resultRules(array $tabs, array $sortColumns): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1', 'max:'.LimitSearchPage::DEFAULT_MAX_PAGE],
            'tab' => ['nullable', 'string', Rule::in($tabs)],
            'sort' => ['nullable', 'string', Rule::in($sortColumns)],
            'direction' => ['nullable', 'string', 'in:asc,desc'],
            'q' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'substances.array' => self::MESSAGE,
            'substances.max' => 'Please select at most 1000 substances.',
            'substances.*.regex' => 'A selected substance is not valid.',
            'substances.*.exists' => 'A selected substance does not exist.',
            'filter.array' => 'The column filter is not valid.',
            'filter.*.string' => 'A column filter value must be text.',
            'filter.*.max' => 'A column filter value may have at most 255 characters.',
            'filter.concentration_value.numeric' => 'The effect value filter must be a number.',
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
        $route = preg_replace('/\.search\.(search|export)$/', '.search.filter', (string) $this->route()?->getName());

        throw new HttpResponseException(redirect()->route($route)->withErrors($validator));
    }
}

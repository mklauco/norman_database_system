<?php

declare(strict_types=1);

namespace App\Http\Requests\Indoor;

use App\Models\Indoor\IndoorDataCountry;
use App\Models\Indoor\IndoorDataDcoe;
use App\Models\Indoor\IndoorDataDic;
use App\Models\Indoor\IndoorDataDtoe;
use App\Models\Indoor\IndoorDataMatrix;
use App\Models\Indoor\IndoorMain;
use App\Models\SLE\SuspectListExchangeSource;
use App\Models\Susdat\Category;
use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class SearchIndoorRequest extends FormRequest
{
    /**
     * List fields: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'matrixSearch',
        'environmentTypeSearch',
        'environmentCategorySearch',
        'concentrationIndicatorSearch',
        'sourceSearch',
        'categoriesSearch',
        'substances',
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'indoor.search.filter';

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
     * Item rules for one id list: positive whole numbers that exist in the table the filter form takes its options from.
     *
     * @return array<int, mixed>
     */
    private function idItemRules(Exists|In $rule): array
    {
        return ['regex:/^[1-9][0-9]{0,9}$/', $rule];
    }

    /**
     * Countries the filter form offers: the abbreviations present in the indoor data that have a name in the country list.
     */
    private function offeredCountriesRule(): In
    {
        $present = IndoorMain::query()
            ->whereNotNull('country')
            ->distinct()
            ->pluck('country')
            ->map(static fn (mixed $abbreviation): string => trim((string) $abbreviation))
            ->all();

        return Rule::in(
            IndoorDataCountry::query()->whereIn('abbreviation', $present)->pluck('abbreviation')->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,8}$/'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ];

        $items = [
            'matrixSearch' => Rule::exists(IndoorDataMatrix::class, 'id'),
            'environmentTypeSearch' => Rule::exists(IndoorDataDtoe::class, 'id'),
            'environmentCategorySearch' => Rule::exists(IndoorDataDcoe::class, 'id'),
            'concentrationIndicatorSearch' => Rule::exists(IndoorDataDic::class, 'id'),
            'sourceSearch' => Rule::exists(SuspectListExchangeSource::class, 'id')->where('show', 1)->whereNotNull('order'),
            'categoriesSearch' => Rule::exists(Category::class, 'id'),
            'substances' => Rule::exists(Substance::class, 'id'),
        ];

        foreach (self::LIST_FIELDS as $field) {
            $rules[$field] = ['nullable', 'list'];

            if ($field === 'countrySearch') {
                $rules['countrySearch.*'] = ['regex:/^[A-Z]{2}$/', $this->offeredCountriesRule()];

                continue;
            }

            $rules[$field.'.*'] = $this->idItemRules($items[$field]);
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'countrySearch' => 'Country',
            'countrySearch.*' => 'Country',
            'matrixSearch' => 'Matrix',
            'matrixSearch.*' => 'Matrix',
            'environmentTypeSearch' => 'Environment Type',
            'environmentTypeSearch.*' => 'Environment Type',
            'environmentCategorySearch' => 'Environment Category',
            'environmentCategorySearch.*' => 'Environment Category',
            'concentrationIndicatorSearch' => 'Concentration Indicator',
            'concentrationIndicatorSearch.*' => 'Concentration Indicator',
            'sourceSearch' => 'SLE Source',
            'sourceSearch.*' => 'SLE Source',
            'categoriesSearch' => 'Use category',
            'categoriesSearch.*' => 'Use category',
            'substances' => 'Substance',
            'substances.*' => 'Substance',
            'displayOption' => 'Display option',
            'page' => 'Page',
            'query_log_id' => 'Query log',
        ];
    }
}

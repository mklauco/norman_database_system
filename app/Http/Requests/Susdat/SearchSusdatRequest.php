<?php

declare(strict_types=1);

namespace App\Http\Requests\Susdat;

use App\Models\SLE\SuspectListExchangeSource;
use App\Models\Susdat\Category;
use App\Models\Susdat\Substance;
use App\Models\Susdat\UseCategory;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SearchSusdatRequest extends FormRequest
{
    /**
     * Search flag => the list field it switches on.
     *
     * @var array<string, string>
     */
    public const FLAGS = [
        'searchCategory' => 'categoriesSearch',
        'searchSource' => 'sourcesSearch',
        'searchSubstance' => 'substancesSearch',
    ];

    private const ID_PATTERN = '/^[1-9][0-9]{0,9}$/D';

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'substances.search.filter';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Re-read the validated fields from the raw query string, because the global TrimStrings middleware would
     * otherwise turn " 5" into "5"; decode JSON-encoded list fields and drop empty ("" / null) entries. Anything
     * that does not decode to an array is kept as sent so validation rejects it.
     */
    protected function prepareForValidation(): void
    {
        parse_str((string) $this->server->get('QUERY_STRING', ''), $raw);

        $prepared = [];

        foreach ([...array_keys(self::FLAGS), 'order_by_column', 'order_by_direction', ...self::FLAGS] as $field) {
            if (! array_key_exists($field, $raw)) {
                continue;
            }

            $value = $raw[$field];

            if ($value === '') {
                $prepared[$field] = null;

                continue;
            }

            if (in_array($field, self::FLAGS, true) && is_string($value) && trim($value) !== '') {
                $json = json_decode($value, true);

                if (is_array($json)) {
                    $value = $json;
                }
            }

            if (is_array($value) && in_array($field, self::FLAGS, true)) {
                $isList = array_is_list($value);
                $value = array_filter($value, static fn (mixed $item): bool => $item !== '' && $item !== null);
                $value = $isList ? array_values($value) : $value;
            }

            $prepared[$field] = $value;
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
            'order_by_column' => ['nullable', 'string', 'regex:/^[0-9]$/D'],
            'order_by_direction' => ['nullable', 'string', 'regex:/^[01]$/D'],
        ];

        $offered = [
            'categoriesSearch' => fn (array $ids): array => $this->existingIds($this->categoryIdQuery(), $ids),
            'sourcesSearch' => fn (array $ids): array => $this->existingIds(
                SuspectListExchangeSource::query()->where('show', 1)->whereNotNull('order'),
                $ids
            ),
            'substancesSearch' => fn (array $ids): array => $this->existingIds(Substance::query(), $ids),
        ];

        foreach (self::FLAGS as $flag => $field) {
            $rules[$flag] = ['nullable', 'string', 'in:0,1'];
            $rules[$field] = [
                'nullable',
                'list',
                Rule::requiredIf(fn (): bool => $this->input($flag) === '1'),
                function (string $attribute, mixed $value, Closure $fail) use ($offered, $field): void {
                    if (! is_array($value)) {
                        return;
                    }

                    $ids = [];
                    foreach ($value as $item) {
                        if ((is_string($item) || is_int($item)) && preg_match(self::ID_PATTERN, (string) $item) === 1) {
                            $ids[(int) $item] = (int) $item;
                        }
                    }

                    if ($ids !== [] && count($offered[$field](array_values($ids))) !== count($ids)) {
                        $fail('The '.$this->attributes()[$field].' contains an id that does not exist or is not offered by the filter.');
                    }
                },
            ];
            $rules[$field.'.*'] = ['regex:'.self::ID_PATTERN];
        }

        return $rules;
    }

    /**
     * Only one search type may be active in a request.
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $active = array_filter(array_keys(self::FLAGS), fn (string $flag): bool => $this->input($flag) === '1');

                if (count($active) > 1) {
                    $validator->errors()->add('searchCategory', 'Only one search can be used at once, but these were sent together: '.implode(', ', $active).'.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'categoriesSearch' => 'categories search',
            'sourcesSearch' => 'sources search',
            'substancesSearch' => 'substances search',
            'categoriesSearch.*' => 'categories search entry',
            'sourcesSearch.*' => 'sources search entry',
            'substancesSearch.*' => 'substances search entry',
            'searchCategory' => 'search category',
            'searchSource' => 'search source',
            'searchSubstance' => 'search substance',
            'order_by_column' => 'order by column',
            'order_by_direction' => 'order by direction',
        ];
    }

    /**
     * Categories the filter form offers: the use-category tree once it exists, the legacy flat list before.
     *
     * @return Builder<Model>
     */
    private function categoryIdQuery(): Builder
    {
        $treeAvailable = Cache::remember('use_category_tree_available', 60, function (): bool {
            return Schema::hasTable('susdat_use_categories') && UseCategory::query()->exists();
        });

        return $treeAvailable ? UseCategory::query() : Category::query();
    }

    /**
     * One query for the whole list.
     *
     * @param  Builder<Model>  $query
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function existingIds(Builder $query, array $ids): array
    {
        return $query->whereIn('id', $ids)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
    }
}

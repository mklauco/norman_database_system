<?php

declare(strict_types=1);

namespace App\Http\Requests\Literature;

use App\Models\Backend\File;
use App\Models\Backend\Project;
use App\Models\List\Country;
use App\Models\List\Matrix;
use App\Models\List\Tissue;
use App\Models\Literature\Species;
use App\Models\Literature\TypeOfNumericQuantity;
use App\Models\Susdat\Category;
use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class SearchLiteratureRequest extends FormRequest
{
    /**
     * Multiselect fields: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'speciesSearch',
        'typeOfNumericQuantitySearch',
        'classSearch',
        'tissueSearch',
        'matrixSearch',
        'categoriesSearch',
        'fileSearch',
        'projectSearch',
    ];

    /**
     * Database entity id of the Literature module in the files table.
     */
    private const LITERATURE_ENTITY_ID = 17;

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'literature.search.filter';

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

        foreach ([...self::LIST_FIELDS, 'substances'] as $field) {
            $value = $this->input($field);

            if (is_string($value) && trim($value) !== '' && $field !== 'substances') {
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
     * Files the file filter offers: not deleted files of the Literature module.
     */
    private function offeredFilesRule(): In
    {
        return Rule::in(
            File::query()->byDatabaseEntity(self::LITERATURE_ENTITY_ID)->notDeleted()->pluck('id')->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'substances' => ['nullable', 'list'],
            'substances.*' => $this->idItemRules(Rule::exists(Substance::class, 'id')),
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/'],
            'query_log_id' => ['nullable', 'regex:/^[0-9]{1,18}$/'],
        ];

        $items = [
            'countrySearch' => $this->idItemRules(Rule::exists(Country::class, 'id')),
            'speciesSearch' => $this->idItemRules(Rule::exists(Species::class, 'id')),
            'typeOfNumericQuantitySearch' => $this->idItemRules(Rule::exists(TypeOfNumericQuantity::class, 'id')),
            'classSearch' => ['string', 'max:255', Rule::exists(Species::class, 'class')],
            'tissueSearch' => $this->idItemRules(Rule::exists(Tissue::class, 'id')),
            'matrixSearch' => $this->idItemRules(Rule::exists(Matrix::class, 'id')),
            'categoriesSearch' => $this->idItemRules(Rule::exists(Category::class, 'id')),
            'fileSearch' => $this->filled('fileSearch') ? $this->idItemRules($this->offeredFilesRule()) : ['regex:/^[1-9][0-9]{0,9}$/'],
            'projectSearch' => $this->idItemRules(Rule::exists(Project::class, 'id')),
        ];

        foreach (self::LIST_FIELDS as $field) {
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
            'countrySearch' => 'country',
            'speciesSearch' => 'species',
            'typeOfNumericQuantitySearch' => 'type of numeric quantity',
            'classSearch' => 'class',
            'tissueSearch' => 'tissue',
            'matrixSearch' => 'sample matrix',
            'categoriesSearch' => 'use category',
            'fileSearch' => 'file',
            'projectSearch' => 'project',
            'substances' => 'substance',
            'displayOption' => 'display option',
            'query_log_id' => 'query log',
        ];

        foreach ([...self::LIST_FIELDS, 'substances'] as $field) {
            $names[$field.'.*'] = $names[$field].' entry';
        }

        return $names;
    }
}

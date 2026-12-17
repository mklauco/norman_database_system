<?php

declare(strict_types=1);

namespace App\Http\Requests\EmpodatSuspect;

use App\Models\Backend\File;
use App\Models\Empodat\SearchCountries;
use App\Models\Empodat\SearchMatrix;
use App\Models\List\AnalyticalMethod;
use App\Models\List\ConcentrationIndicator;
use App\Models\List\DataSourceLaboratory;
use App\Models\List\DataSourceOrganisation;
use App\Models\List\QualityEmpodatAnalyticalMethods;
use App\Models\List\TypeDataSource;
use App\Models\SLE\SuspectListExchangeSource;
use App\Models\Susdat\Category;
use App\Models\Susdat\Substance;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\In;

class SearchEmpodatSuspectRequest extends FormRequest
{
    /**
     * files.database_entity_id of EMPODAT Suspect files.
     */
    private const SUSPECT_DATABASE_ENTITY_ID = 18;

    /**
     * Multiselect fields: sent either as a JSON string (["5","31"]) or as field[] arrays.
     *
     * @var list<string>
     */
    public const LIST_FIELDS = [
        'countrySearch',
        'matrixSearch',
        'sourceSearch',
        'analyticalMethodSearch',
        'categoriesSearch',
        'typeDataSourcesSearch',
        'concentrationIndicatorSearch',
        'qualityAnalyticalMethodsSearch',
        'dataSourceLaboratorySearch',
        'dataSourceOrganisationSearch',
        'fileSearch',
        'confidenceLevelSearch',
    ];

    /**
     * Columns the result table can be sorted by.
     *
     * @var list<string>
     */
    private const SORT_COLUMNS = ['id', 'concentration', 'units', 'ip_max', 'hrms', 'substance', 'country', 'sample_code', 'station', 'year'];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'empodat_suspect.search.filter';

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
    private function idItemRules(Exists|In|null $rule): array
    {
        return array_filter(['regex:/^[1-9][0-9]{0,9}$/', $rule]);
    }

    /**
     * Files the filter form offers: the EMPODAT Suspect files visible to the user (one query per request, only when fileSearch is filled).
     */
    private function offeredFilesRule(): ?In
    {
        if (! $this->filled('fileSearch')) {
            return null;
        }

        return Rule::in(
            File::query()
                ->where('files.database_entity_id', self::SUSPECT_DATABASE_ENTITY_ID)
                ->visibleTo($this->user())
                ->pluck('files.id')
                ->all()
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $year = (int) date('Y');

        $yearFromRules = ['nullable', 'regex:/^[0-9]+$/', 'integer', 'between:1900,'.$year];

        if ($this->filled('year_to')) {
            $yearFromRules[] = 'lte:year_to';
        }

        $rules = [
            'substances' => ['nullable', 'list'],
            'substances.*' => $this->idItemRules(Rule::exists(Substance::class, 'id')),
            'year_from' => $yearFromRules,
            'year_to' => ['nullable', 'regex:/^[0-9]+$/', 'integer', 'between:1900,'.$year],
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
            'sort' => ['nullable', 'string', Rule::in(self::SORT_COLUMNS)],
            'direction' => ['nullable', 'string', Rule::in(['asc', 'desc', 'ASC', 'DESC'])],
            'page' => ['nullable', 'regex:/^[1-9][0-9]{0,9}$/'],
            'query_log_id' => ['nullable', 'regex:/^[1-9][0-9]{0,17}$/'],
        ];

        $items = [
            'countrySearch' => Rule::exists(SearchCountries::class, 'country_id'),
            'matrixSearch' => Rule::exists(SearchMatrix::class, 'matrix_id'),
            'sourceSearch' => Rule::exists(SuspectListExchangeSource::class, 'id'),
            'analyticalMethodSearch' => Rule::exists(AnalyticalMethod::class, 'id'),
            'categoriesSearch' => Rule::exists(Category::class, 'id'),
            'typeDataSourcesSearch' => Rule::exists(TypeDataSource::class, 'id'),
            'concentrationIndicatorSearch' => Rule::exists(ConcentrationIndicator::class, 'id'),
            'qualityAnalyticalMethodsSearch' => Rule::exists(QualityEmpodatAnalyticalMethods::class, 'id'),
            'dataSourceLaboratorySearch' => Rule::exists(DataSourceLaboratory::class, 'id'),
            'dataSourceOrganisationSearch' => Rule::exists(DataSourceOrganisation::class, 'id'),
            'fileSearch' => $this->offeredFilesRule(),
        ];

        foreach (self::LIST_FIELDS as $field) {
            $rules[$field] = ['nullable', 'list'];
            $rules[$field.'.*'] = $field === 'confidenceLevelSearch'
                ? ['regex:/^[1-5]$/']
                : $this->idItemRules($items[$field]);
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fileSearch.*.in' => 'The selected source file is not available. Please choose files from the offered list.',
        ];
    }
}

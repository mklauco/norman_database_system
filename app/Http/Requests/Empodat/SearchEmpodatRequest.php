<?php

declare(strict_types=1);

namespace App\Http\Requests\Empodat;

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

class SearchEmpodatRequest extends FormRequest
{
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
    ];

    /**
     * On failure the user is sent back to the filter page.
     */
    protected $redirectRoute = 'codsearch.filter';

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
    private function idItemRules(Exists $exists): array
    {
        return ['regex:/^[1-9][0-9]{0,9}$/', $exists];
    }

    /**
     * Files the filter form offers: EMPODAT files that are not deleted and, unless the user may see protected files, not protected.
     */
    private function offeredFilesRule(): Exists
    {
        $user = $this->user();
        $seesProtected = $user !== null && ($user->hasRole('super_admin') || $user->hasRole('admin') || $user->hasRole('empodat'));

        return Rule::exists(File::class, 'id')->where(function ($query) use ($seesProtected): void {
            $query->where('database_entity_id', File::EMPODAT_DATABASE_ENTITY_ID)
                ->where('is_deleted', false);

            if (! $seesProtected) {
                $query->where('is_protected', false);
            }
        });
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
            'id_from' => ['nullable', 'regex:/^[0-9]+$/', 'integer'],
            'id_to' => ['nullable', 'regex:/^[0-9]+$/', 'integer'],
            'id_type' => ['nullable', 'string', 'max:50'],
            'displayOption' => ['nullable', 'regex:/^[01]$/'],
        ];

        $items = [
            'countrySearch' => Rule::exists(SearchCountries::class, 'country_id'),
            'matrixSearch' => Rule::exists(SearchMatrix::class, 'matrix_id'),
            'sourceSearch' => Rule::exists(SuspectListExchangeSource::class, 'id')->where('show', 1)->whereNotNull('order'),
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
            $rules[$field.'.*'] = $this->idItemRules($items[$field]);
        }

        return $rules;
    }
}

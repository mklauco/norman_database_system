<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\EcotoxSubstanceSearchRequest;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxComparativeTableConfig;
use App\Models\Ecotox\EcotoxComparativeTableInputValues;
use App\Models\Ecotox\EcotoxFile;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxHarmonised;
use App\Models\Ecotox\EcotoxMainFinalChange;
use App\Models\Ecotox\EcotoxOriginal;
use App\Models\Susdat\Substance;
use App\Support\EcotoxNumberFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class EcotoxController extends Controller
{
    /**
     * The four result tables of the legacy Ecotox data search (legacy `ecotoxShow.php`, rows chosen by
     * `getEcotoxDataType()` in `inc/functions.php`). Records of any other category or habitat are only
     * under "All Results".
     *
     * @var array<string, array{label: string, description: string, matrix_habitat: list<string>, acute_or_chronic: list<string>}>
     */
    private const RESULT_TABS = [
        'freshwater-acute' => [
            'label' => 'Freshwater - Acute',
            'description' => 'Tests marked acute or sub-acute, in freshwater or other habitats.',
            'matrix_habitat' => ['freshwater', 'other'],
            'acute_or_chronic' => ['acute', 'sub-acute'],
        ],
        'freshwater-chronic' => [
            'label' => 'Freshwater - Chronic',
            'description' => 'Tests marked chronic, sub-chronic or not reported, in freshwater or other habitats.',
            'matrix_habitat' => ['freshwater', 'other'],
            'acute_or_chronic' => ['chronic', 'sub-chronic', 'not reported'],
        ],
        'marine-acute' => [
            'label' => 'Marine Water - Acute',
            'description' => 'Tests marked acute or sub-acute, in marine water.',
            'matrix_habitat' => ['marine water'],
            'acute_or_chronic' => ['acute', 'sub-acute'],
        ],
        'marine-chronic' => [
            'label' => 'Marine Water - Chronic',
            'description' => 'Tests marked chronic, sub-chronic or not reported, in marine water.',
            'matrix_habitat' => ['marine water'],
            'acute_or_chronic' => ['chronic', 'sub-chronic', 'not reported'],
        ],
    ];

    /**
     * The tab that lists every record of the search (an NDS 2.0 addition to the legacy tables).
     */
    private const ALL_RESULTS_TAB = [
        'label' => 'All Results',
        'description' => 'Every record of this search, including those that fit none of the four compartment tabs.',
    ];

    /**
     * Columns with a dropdown filter on the results page, key => header label (legacy `functionsForm.php`: one exact
     * match dropdown per column of the result table).
     *
     * @var array<string, string>
     */
    private const FILTER_COLUMNS = [
        'taxonomic_group' => 'Taxonomic group',
        'scientific_name' => 'Scientific name',
        'endpoint' => 'Endpoint',
        'duration' => 'Duration',
        'effect_measurement' => 'Effect measurement',
        'test_type' => 'Test type',
        'standard_test' => 'Standard test',
        'test_item' => 'Effect based on',
        'ph' => 'pH',
        'exposure_regime' => 'Exposure regime',
        'purity' => 'Purity [%]',
        'concentration_value' => 'Effect value [µg/L]',
        'measured_or_nominal' => 'Measured or nominal',
        'reference_id' => 'Reference',
    ];

    /**
     * Filter columns that only the CRED roles (super_admin, admin, ecotox) see (legacy `functionsForm.php`).
     *
     * @var array<string, string>
     */
    private const EDITOR_FILTER_COLUMNS = [
        'reliability_study' => 'Reliability score',
        'use_study' => 'Use of study',
    ];

    /**
     * Columns every visitor can sort on (legacy `cca_ecotoxShow.js`: every column header sorts).
     *
     * @var list<string>
     */
    private const SORT_COLUMNS = [
        'ecotox_id', 'taxonomic_group', 'scientific_name', 'endpoint', 'duration', 'effect_measurement', 'test_type',
        'standard_test', 'test_item', 'ph', 'exposure_regime', 'purity', 'concentration_qualifier',
        'concentration_value', 'measured_or_nominal', 'reference_id',
    ];

    /**
     * Sort columns added for the CRED roles.
     *
     * @var list<string>
     */
    private const EDITOR_SORT_COLUMNS = ['reliability_study', 'use_study', 'editor'];

    /**
     * Columns the search box looks in (legacy global search of `cca_ecotoxShow.js`); every visitor.
     *
     * @var list<string>
     */
    private const SEARCH_COLUMNS = [
        'ecotox_id', 'taxonomic_group', 'scientific_name', 'common_name', 'endpoint', 'duration',
        'effect_measurement', 'test_type', 'standard_test', 'test_item', 'ph', 'exposure_regime', 'purity',
        'concentration_qualifier', 'concentration_value::text', 'unit_concentration', 'measured_or_nominal',
        'reference_id',
    ];

    /**
     * Search columns added for the CRED roles.
     *
     * @var list<string>
     */
    private const EDITOR_SEARCH_COLUMNS = ['reliability_study', 'use_study'];

    /**
     * The name of the editor of a record, as a SQL expression (search and sort of the Editor column).
     */
    private const EDITOR_NAME_SQL = "(SELECT CONCAT_WS(' ', users.first_name, users.last_name) FROM users WHERE users.id = ecotox_main_3.editor)";

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        // Fetch data from all three Ecotox models for the given ecotox_id
        $ecotoxFinal = EcotoxFinal::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        $ecotoxOriginal = EcotoxOriginal::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        $ecotoxHarmonised = EcotoxHarmonised::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        if (! $ecotoxFinal && ! $ecotoxOriginal && ! $ecotoxHarmonised) {
            return response()->json(['error' => 'Record not found'], 404);
        }

        // Helper function to get value from models
        $display = fn (mixed $value): mixed => is_float($value) ? EcotoxNumberFormat::stored($value) : ($value ?? '');
        $getValue = function ($field) use ($ecotoxOriginal, $ecotoxHarmonised, $ecotoxFinal, $display) {
            return [
                'original' => $display($ecotoxOriginal?->$field),
                'harmonised' => $display($ecotoxHarmonised?->$field),
                'final' => $display($ecotoxFinal?->$field),
            ];
        };

        $fileLinks = fn (string $field): ?array => $field === 'study_available' ? [
            'original' => EcotoxFile::linkFor($ecotoxOriginal?->study_available, EcotoxFile::SOURCE_STUDY),
            'harmonised' => EcotoxFile::linkFor($ecotoxHarmonised?->study_available, EcotoxFile::SOURCE_STUDY),
            'final' => EcotoxFile::linkFor($ecotoxFinal?->study_available, EcotoxFile::SOURCE_STUDY),
        ] : null;

        // Generate table data dynamically from EcotoxComparativeTableConfig
        $tableConfigs = EcotoxComparativeTableConfig::orderBy('order')->get();
        $tableData = [];

        foreach ($tableConfigs as $config) {
            $group = $config->group;
            $header = $config->header;
            $columnName = $config->column_name;
            $columnId = $config->column_id;

            // Get input values for this column
            $inputValues = EcotoxComparativeTableInputValues::where('column_name', $columnName)
                ->pluck('input_value')
                ->toArray();

            // Initialize group if it doesn't exist
            if (! isset($tableData[$group])) {
                $tableData[$group] = [];
            }

            // Add the field to the group using header as parameter name, column_name for data retrieval, and column_id for admin display
            $tableData[$group][$header] = [
                'data' => $getValue($columnName),
                'files' => $fileLinks($columnName),
                'column_id' => $columnId,
                'is_editable' => $config->is_editable ?? false,
                'input_type' => $config->input_type ?? 'text',
                'input_values' => $inputValues,
            ];
        }

        $substance = $ecotoxFinal?->substance ?? $ecotoxOriginal?->substance ?? $ecotoxHarmonised?->substance;

        return response()->json([
            'ecotox_id' => $id,
            'substance' => $substance === null ? null : [
                'name' => $substance->name,
                'cas_number' => $substance->cas_number,
                'prefixed_code' => $substance->prefixed_code,
            ],
            'table_data' => $tableData,
        ]);
    }

    /**
     * Display the form view for the specified resource.
     */
    public function showForm(string $id)
    {
        // Fetch data from all three Ecotox models for the given ecotox_id
        $ecotoxFinal = EcotoxFinal::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        $ecotoxOriginal = EcotoxOriginal::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        $ecotoxHarmonised = EcotoxHarmonised::with(['substance'])
            ->where('ecotox_id', $id)
            ->first();

        if (! $ecotoxFinal && ! $ecotoxOriginal && ! $ecotoxHarmonised) {
            abort(404, 'Record not found');
        }

        // Helper function to get value from models
        $display = fn (mixed $value): mixed => is_float($value) ? EcotoxNumberFormat::stored($value) : ($value ?? '');
        $getValue = function ($field) use ($ecotoxOriginal, $ecotoxHarmonised, $ecotoxFinal, $display) {
            return [
                'original' => $display($ecotoxOriginal?->$field),
                'harmonised' => $display($ecotoxHarmonised?->$field),
                'final' => $display($ecotoxFinal?->$field),
                'final_input' => is_float($ecotoxFinal?->$field) ? EcotoxNumberFormat::csv($ecotoxFinal->$field) : ($ecotoxFinal?->$field ?? ''),
            ];
        };

        $fileLinks = fn (string $field): ?array => $field === 'study_available' ? [
            'original' => EcotoxFile::linkFor($ecotoxOriginal?->study_available, EcotoxFile::SOURCE_STUDY),
            'harmonised' => EcotoxFile::linkFor($ecotoxHarmonised?->study_available, EcotoxFile::SOURCE_STUDY),
            'final' => EcotoxFile::linkFor($ecotoxFinal?->study_available, EcotoxFile::SOURCE_STUDY),
        ] : null;

        // Generate table data dynamically from EcotoxComparativeTableConfig
        $tableConfigs = EcotoxComparativeTableConfig::orderBy('order')->get();
        $tableData = [];
        $tableRows = [];

        foreach ($tableConfigs as $config) {
            $group = $config->group;
            $header = $config->header;
            $columnName = $config->column_name;
            $columnId = $config->column_id;

            // Get input values for this column
            $inputValues = EcotoxComparativeTableInputValues::where('column_name', $columnName)
                ->pluck('input_value')
                ->toArray();

            // Initialize group if it doesn't exist
            if (! isset($tableData[$group])) {
                $tableData[$group] = [];
            }

            // Add the field to the group using header as parameter name, column_name for data retrieval, and column_id for admin_id for admin display
            $tableData[$group][$header] = [
                'data' => $getValue($columnName),
                'files' => $fileLinks($columnName),
                'column_id' => $columnId,
                'column_name' => $columnName,
                'is_editable' => $config->is_editable ?? false,
                'input_type' => $config->input_type ?? 'text',
                'input_values' => $inputValues,
            ];
        }

        // Build table rows for the view (moved from JavaScript)
        $tableSections = [
            'Source',
            'Reference',
            'Categorisation',
            'Test substance',
            'Biotest',
            'Test Organism',
            'Dosing system',
            'Controls and Study design',
            'Test conditions',
            'Statistical design',
            'Biological effect',
            'Evaluation',
        ];

        $rowId = 0;
        foreach ($tableSections as $sectionName) {
            $sectionData = $tableData[$sectionName] ?? [];

            if (! empty($sectionData)) {
                // Add section header
                $tableRows[] = [
                    'id' => 'header-'.$rowId++,
                    'type' => 'header',
                    'title' => $sectionName.' Information',
                ];

                // Add data rows
                $index = 0;
                foreach ($sectionData as $key => $value) {
                    // Check if this column has been edited
                    $hasChanges = EcotoxMainFinalChange::where('ecotox_id', $id)
                        ->where('column_name', $value['column_name'] ?? '')
                        ->exists();

                    $tableRows[] = [
                        'id' => 'data-'.$rowId++,
                        'type' => 'data',
                        'key' => $key,
                        'sectionName' => $sectionName,
                        'columnId' => $value['column_id'],
                        'columnName' => $value['column_name'] ?? '',
                        'original' => $value['data']['original'] ?? '',
                        'harmonised' => $value['data']['harmonised'] ?? '',
                        'final' => $value['data']['final'] ?? '',
                        'originalFile' => $value['files']['original'] ?? null,
                        'harmonisedFile' => $value['files']['harmonised'] ?? null,
                        'finalFile' => $value['files']['final'] ?? null,
                        'finalInput' => $value['data']['final_input'] ?? '',
                        'isEditable' => $value['is_editable'] ?? false,
                        'inputType' => $value['input_type'] ?? 'text',
                        'dropdownOptions' => ! empty($value['input_values']) ? $value['input_values'] : ['Yes', 'No', 'Unknown', 'Not applicable'],
                        'isOdd' => $index % 2 !== 0,
                        'hasChanges' => $hasChanges,
                    ];
                    $index++;
                }
            }
        }

        $record = [
            'ecotox_id' => $id,
            'substance' => $ecotoxFinal?->substance ?? $ecotoxOriginal?->substance ?? $ecotoxHarmonised?->substance,
            'table_data' => $tableData,
        ];

        return view('ecotox.data.ecotox-form', [
            'recordId' => $id,
            'record' => $record,
            'tableRows' => $tableRows,
            'isSuperAdmin' => Auth::check() && Auth::user()->hasRole('super_admin'),
        ]);
    }

    /**
     * Get changes for a specific ecotox_id and column_name.
     */
    public function getChanges(string $ecotoxId, string $columnName)
    {
        $changes = EcotoxMainFinalChange::with(['user'])
            ->where('ecotox_id', $ecotoxId)
            ->where('column_name', $columnName)
            ->orderBy('change_date', 'desc')
            ->get()
            ->map(function ($change) {
                return [
                    'id' => $change->id,
                    'change_date' => $change->change_date ? $change->change_date->format('Y-m-d H:i:s') : '',
                    'user_name' => $change->user ? $change->user->getFormattedNameAttribute() : 'Unknown',
                    'change_old' => $change->change_old,
                    'change_new' => $change->change_new,
                    'change_type' => $change->change_type,
                ];
            });

        return response()->json($changes);
    }

    public function filter(Request $request)
    {
        return view('ecotox.filter', [
            'request' => $request,
        ]);
    }

    public function search(EcotoxSubstanceSearchRequest $request)
    {
        // dd($request->all());
        // Initialize search parameters array to track what filters were applied
        $searchParameters = [];

        $substances = $this->requestedSubstances($request);

        if ($substances === []) {
            // If no substances specified, merge empty array to avoid errors
            $request->merge(['substances' => []]);
            // Return early as we require at least one substance
            session()->flash('info', 'Please select at least one substance to search.');

            return redirect()->route('ecotox.data.search.filter');
        }

        // Start with a base query with necessary relationships
        $resultsObjects = $this->substanceQuery($substances);
        $searchParameters['substances'] = Substance::whereIn('id', $substances)->pluck('name');

        // Get the full request data for logging
        $main_request = $request->all();

        $tabCounts = $this->countResultTabs($resultsObjects);

        // Get total count from database entity
        $database_key = 'ecotox.ecotox';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        // Log the search once, on its first request; pages, tabs and sorting are the same search
        $queryLogId = null;
        if (! $request->hasAny(['page', 'tab', 'sort', 'filter', 'q'])) {
            $now = now();
            $bindings = $resultsObjects->getBindings();
            $sql = vsprintf(str_replace('?', "'%s'", $resultsObjects->toSql()), $bindings);

            try {
                $queryLogId = QueryLog::insertGetId([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => auth()->check() ? auth()->id() : null,
                    ...QueryLog::visitorColumns(),
                    'total_count' => $resultsObjectsCount,
                    'actual_count' => $tabCounts['all'],
                    'database_key' => $database_key,
                    'query_hash' => hash('sha256', $sql),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Exception $e) {
                if (Auth::check() && Auth::user()->hasRole('super_admin')) {
                    session()->flash('failure', 'Query logging error: '.$e->getMessage());
                } else {
                    session()->flash('error', 'An error occurred while processing your request.');
                }
            }
        } else {
            $queryLogId = $this->ownQueryLogId($request, 'ecotox.ecotox');
        }

        $isEditor = Auth::check() && Auth::user()->hasAnyRole(['super_admin', 'admin', 'ecotox']);
        $query = $this->resultsQuery($request, $resultsObjects, $isEditor);
        $activeTab = $query['activeTab'];
        $filterColumns = $query['filterColumns'];
        $activeFilters = $query['activeFilters'];
        $searchText = $query['searchText'];
        $sortColumn = $query['sortColumn'];
        $sortDirection = $query['sortDirection'];
        $tabTotal = $tabCounts[$activeTab];

        $filteredTotal = $query['words'] !== [] || $activeFilters !== []
            ? (int) (clone $query['filtered'])->toBase()->reorder()->count()
            : $tabTotal;

        $filterOptions = $this->filterOptions($query['searchQuery'], $filterColumns, $activeFilters);
        $resultsObjects = $query['ordered'];

        $resultsObjects = $resultsObjects->paginate(200)->withQueryString();

        if ($queryLogId !== null) {
            $resultsObjects->appends(['query_log_id' => $queryLogId]);
        }

        $references = EcotoxHarmonised::query()
            ->whereIn('ecotox_id', $resultsObjects->getCollection()->pluck('ecotox_id')->filter()->unique()->values()->all())
            ->get(['ecotox_id', 'authors', 'year_publication', 'study_title', 'bibliographic_source'])
            ->keyBy('ecotox_id');

        // Return the view with results and metadata
        return view('ecotox.index', [
            'resultsObjects' => $resultsObjects,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => $queryLogId,
            'request' => $request,
            'searchParameters' => $searchParameters,
            'sortColumn' => $sortColumn,
            'sortDirection' => $sortDirection,
            'tabs' => ['all' => self::ALL_RESULTS_TAB] + array_map(
                fn (array $tab): array => ['label' => $tab['label'], 'description' => $tab['description']],
                self::RESULT_TABS
            ),
            'tabCounts' => $tabCounts,
            'activeTab' => $activeTab,
            'isEditor' => $isEditor,
            'filterColumns' => $filterColumns,
            'activeFilters' => $activeFilters,
            'filterOptions' => $filterOptions,
            'searchText' => $searchText,
            'filteredTotal' => $filteredTotal,
            'tabTotal' => $tabTotal,
            'references' => $references,
        ], $main_request);
    }

    /**
     * The substance ids of the request (array, or a JSON string of an array), [] when none.
     *
     * @return array<int, mixed>
     */
    private function requestedSubstances(Request $request): array
    {
        $substances = $request->input('substances');

        if (empty($substances)) {
            return [];
        }

        // Handle case when substances is a string (JSON)
        if (is_string($substances)) {
            $substances = json_decode($substances, true);
        }

        // Ensure substances is always an array
        return is_array($substances) ? $substances : [$substances];
    }

    /**
     * @param  array<int, mixed>  $substances
     * @return Builder<EcotoxFinal>
     */
    private function substanceQuery(array $substances): Builder
    {
        return EcotoxFinal::query()->orderBy('ecotox_id', 'asc')->whereIn('substance_id', $substances);
    }

    /**
     * The results of one search: tab, search words, column filters and sorting, shared by the page and the CSV
     * so both have the same rows in the same order.
     *
     * @param  Builder<EcotoxFinal>  $base  the substance query
     * @return array{activeTab: string, filterColumns: array<string, string>, activeFilters: array<string, string>, searchText: string, words: list<string>, sortColumn: string, sortDirection: string, searchQuery: Builder<EcotoxFinal>, filtered: Builder<EcotoxFinal>, ordered: Builder<EcotoxFinal>}
     */
    private function resultsQuery(Request $request, Builder $base, bool $isEditor): array
    {
        // Apply the compartment tab (legacy grouping); the counts cover the whole search
        $requestedTab = $request->input('tab');
        $activeTab = is_string($requestedTab) && array_key_exists($requestedTab, self::RESULT_TABS) ? $requestedTab : 'all';

        if ($activeTab !== 'all') {
            $base = $base
                ->whereIn('matrix_habitat', self::RESULT_TABS[$activeTab]['matrix_habitat'])
                ->whereIn('acute_or_chronic', self::RESULT_TABS[$activeTab]['acute_or_chronic']);
        }

        $filterColumns = self::FILTER_COLUMNS + ($isEditor ? self::EDITOR_FILTER_COLUMNS : []);
        $activeFilters = $this->validatedFilters($request, $filterColumns);
        $searchText = $this->validatedSearchText($request);
        $words = $searchText === '' ? [] : array_slice(preg_split('/\s+/u', $searchText) ?: [], 0, 10);

        // Search words and column filters run in SQL over the whole tab (legacy `functionsForm.php`)
        $searchQuery = $this->applySearch(clone $base, $words, $isEditor);
        $filtered = $this->applyFilters(clone $searchQuery, $activeFilters);

        // Sorting: default is the first column, as in legacy. reorder() is required because the base query sets an order.
        $sortColumn = $this->validatedSortColumn($request, $isEditor);
        $sortDirection = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $ordered = $this->applySort(
            (clone $filtered)->reorder()->with(['editorUser']),
            $sortColumn,
            $sortDirection
        );

        return [
            'activeTab' => $activeTab,
            'filterColumns' => $filterColumns,
            'activeFilters' => $activeFilters,
            'searchText' => $searchText,
            'words' => $words,
            'sortColumn' => $sortColumn,
            'sortDirection' => $sortDirection,
            'searchQuery' => $searchQuery,
            'filtered' => $filtered,
            'ordered' => $ordered,
        ];
    }

    /**
     * CSV of every row of the current tab, as filtered and sorted on the results page.
     */
    public function exportCsv(EcotoxSubstanceSearchRequest $request)
    {
        // Disable debugbar and query log to prevent memory issues
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $substances = $this->requestedSubstances($request);

        if ($substances === []) {
            $request->merge(['substances' => []]);
            session()->flash('info', 'Please select at least one substance to search.');

            return redirect()->route('ecotox.data.search.filter');
        }

        $isEditor = Auth::check() && Auth::user()->hasAnyRole(['super_admin', 'admin', 'ecotox']);
        $query = $this->resultsQuery($request, $this->substanceQuery($substances), $isEditor);
        $activeTab = $query['activeTab'];

        $headers = [
            'Biotest ID', 'Taxonomic group', 'Scientific name', 'Endpoint', 'Duration', 'Effect measurement',
            'Test type', 'Standard test', 'Effect based on', 'pH', 'Exposure regime', 'Purity [%]', 'Qualifier',
            'Effect value [µg/L]', 'Unit', 'Measured or nominal',
        ];
        if ($isEditor) {
            $headers[] = 'Reliability score';
        }
        $headers[] = 'Reference';
        if ($isEditor) {
            array_push($headers, 'Use of study', 'Editor');
        }

        $prefix = count($substances) === 1 && ($substance = Substance::find($substances[0])) !== null
            ? 'ecotox_data_'.$substance->prefixed_code.'_'
            : 'ecotox_data_';
        $filename = $prefix.$activeTab.'_'.now()->format('Ymd').'.csv';

        $exportDownload = $this->startExportRecord($request, $filename, 'ecotox.ecotox');
        $startedAt = microtime(true);

        return response()->streamDownload(function () use ($query, $headers, $isEditor, $exportDownload, $startedAt): void {
            try {
                $handle = fopen('php://output', 'w');
                $bytes = (int) fputcsv($handle, $headers);
                $rows = 0;

                foreach ($query['ordered']->lazy(500) as $e) {
                    $row = [
                        $e->ecotox_id, $e->taxonomic_group, $e->scientific_name, $e->endpoint, $e->duration,
                        $e->effect_measurement, $e->test_type, $e->standard_test, $e->test_item, $e->ph,
                        $e->exposure_regime, $e->purity, $e->concentration_qualifier,
                        EcotoxNumberFormat::csv($e->concentration_value), $e->unit_concentration, $e->measured_or_nominal,
                    ];
                    if ($isEditor) {
                        $row[] = $e->reliability_study;
                    }
                    $row[] = $e->reference_id;
                    if ($isEditor) {
                        array_push($row, $e->use_study, $e->editorUser?->full_name);
                    }
                    $bytes += (int) fputcsv($handle, array_map(fn ($v) => $v === null ? '' : (string) $v, $row));
                    $rows++;
                }

                fclose($handle);
                $this->completeExportRecord($exportDownload, $rows, $bytes, $startedAt);
            } catch (\Throwable $e) {
                $this->failExportRecord($exportDownload, $e);

                throw $e;
            }
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * Registers a started CSV download of the logged-in user in `export_downloads`.
     */
    private function startExportRecord(Request $request, string $filename, string $databaseKey): ExportDownload
    {
        return ExportDownload::create([
            'user_id' => Auth::id(),
            'filename' => $filename,
            'format' => 'csv',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'database_key' => $databaseKey,
            'status' => 'processing',
            'started_at' => now(),
        ]);
    }

    /**
     * Marks a registered CSV download as completed (rows and bytes counted while streaming).
     */
    private function completeExportRecord(ExportDownload $exportDownload, int $rows, int $bytes, float $startedAt): void
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $pow = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;

        $exportDownload->update([
            'status' => 'completed',
            'record_count' => $rows,
            'file_size_bytes' => $bytes,
            'file_size_formatted' => round($bytes / (1024 ** $pow), 2).' '.$units[$pow],
            'processing_time_seconds' => round(microtime(true) - $startedAt, 2),
            'completed_at' => now(),
        ]);
    }

    /**
     * Marks a registered CSV download as failed with the reason.
     */
    private function failExportRecord(ExportDownload $exportDownload, \Throwable $e): void
    {
        $exportDownload->update([
            'status' => 'failed',
            'message' => mb_substr($e->getMessage(), 0, 1000),
            'completed_at' => now(),
        ]);
    }

    /**
     * The column filters of the request that may be applied: allowed key, a non-empty string of at most 255
     * characters, and a number for the effect value. Everything else is ignored.
     *
     * @param  array<string, string>  $filterColumns
     * @return array<string, string>
     */
    private function validatedFilters(Request $request, array $filterColumns): array
    {
        $input = $request->input('filter');

        if (! is_array($input)) {
            return [];
        }

        $filters = [];

        foreach (array_keys($filterColumns) as $key) {
            $value = $input[$key] ?? null;

            if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255) {
                continue;
            }

            if ($key === 'concentration_value' && (! is_numeric($value) || ! is_finite((float) $value))) {
                continue;
            }

            $filters[$key] = $value;
        }

        return $filters;
    }

    /**
     * The search text of the request (`q`): a string of at most 255 characters after trimming, else ''.
     */
    private function validatedSearchText(Request $request): string
    {
        $text = $request->input('q');

        if (! is_string($text) || mb_strlen(trim($text)) > 255) {
            return '';
        }

        return trim($text);
    }

    private function validatedSortColumn(Request $request, bool $isEditor): string
    {
        $allowed = $isEditor ? array_merge(self::SORT_COLUMNS, self::EDITOR_SORT_COLUMNS) : self::SORT_COLUMNS;
        $sort = $request->input('sort');

        return is_string($sort) && in_array($sort, $allowed, true) ? $sort : 'ecotox_id';
    }

    /**
     * Every word has to be found in at least one of the search columns (case-insensitive, bound values).
     *
     * @param  Builder<EcotoxFinal>  $query
     * @param  list<string>  $words
     * @return Builder<EcotoxFinal>
     */
    private function applySearch(Builder $query, array $words, bool $isEditor): Builder
    {
        $columns = $isEditor ? array_merge(self::SEARCH_COLUMNS, self::EDITOR_SEARCH_COLUMNS) : self::SEARCH_COLUMNS;

        if ($isEditor) {
            $columns[] = self::EDITOR_NAME_SQL;
        }

        foreach ($words as $word) {
            $pattern = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $word).'%';
            $sql = implode(' OR ', array_map(fn (string $column): string => $column.' ILIKE ?', $columns));

            $query->whereRaw('('.$sql.')', array_fill(0, count($columns), $pattern));
        }

        return $query;
    }

    /**
     * Exact-match column filters; text ignores case and trailing spaces like the legacy collation.
     *
     * @param  Builder<EcotoxFinal>  $query
     * @param  array<string, string>  $filters  keys come from the filter constants only
     * @return Builder<EcotoxFinal>
     */
    private function applyFilters(Builder $query, array $filters): Builder
    {
        foreach ($filters as $column => $value) {
            if ($column === 'concentration_value') {
                $query->whereRaw('concentration_value = CAST(? AS double precision)', [$value]);
            } else {
                $query->whereRaw(sprintf('LOWER(RTRIM(%s)) = LOWER(RTRIM(?))', $column), [$value]);
            }
        }

        return $query;
    }

    /**
     * The values of each filter dropdown: over the tab and the search, with every active filter except the column's own.
     *
     * @param  Builder<EcotoxFinal>  $searchQuery  the tab query with the search words applied
     * @param  array<string, string>  $filterColumns
     * @param  array<string, string>  $activeFilters
     * @return array<string, list<string>>
     */
    private function filterOptions(Builder $searchQuery, array $filterColumns, array $activeFilters): array
    {
        $options = [];

        foreach (array_keys($filterColumns) as $column) {
            $query = $this->applyFilters(clone $searchQuery, array_diff_key($activeFilters, [$column => true]))
                ->toBase()
                ->reorder()
                ->whereNotNull($column);

            if ($column === 'concentration_value') {
                $query->selectRaw('concentration_value::text AS value')
                    ->groupBy('concentration_value')
                    ->orderBy('concentration_value');
            } else {
                // COLLATE "C": the same order on every database locale (the dev database is ICU "sk", where "ch" follows "h")
                $query->selectRaw(sprintf('MIN(%1$s COLLATE "C") AS value', $column))
                    ->whereRaw(sprintf("RTRIM(%s) <> ''", $column))
                    ->groupByRaw(sprintf('LOWER(RTRIM(%s))', $column))
                    ->orderByRaw(sprintf('LOWER(MIN(%s)) COLLATE "C"', $column))
                    ->orderByRaw(sprintf('MIN(%s COLLATE "C")', $column));
            }

            $options[$column] = array_map('strval', $query->pluck('value')->all());
        }

        return $options;
    }

    /**
     * @param  Builder<EcotoxFinal>  $query
     * @return Builder<EcotoxFinal>
     */
    private function applySort(Builder $query, string $column, string $direction): Builder
    {
        $expression = match ($column) {
            'concentration_value' => 'concentration_value',
            'editor' => 'LOWER('.self::EDITOR_NAME_SQL.') COLLATE "C"',
            default => sprintf("LOWER(NULLIF(RTRIM(%s), '')) COLLATE \"C\"", $column),
        };

        // $column comes from the sort whitelist and $direction is asc or desc, never raw request text
        return $query->orderByRaw(sprintf('%s %s NULLS LAST', $expression, $direction))->orderBy('id', 'asc');
    }

    /**
     * Counts the whole search (not only the current page) for "All Results" and each result tab, in one query.
     *
     * @param  Builder<EcotoxFinal>  $query
     * @return array<string, int> keys: 'all' and the keys of RESULT_TABS
     */
    private function countResultTabs(Builder $query): array
    {
        $selects = ['COUNT(*) AS "all"'];
        $bindings = [];

        foreach (self::RESULT_TABS as $key => $tab) {
            $selects[] = sprintf(
                'COUNT(*) FILTER (WHERE matrix_habitat IN (%s) AND acute_or_chronic IN (%s)) AS "%s"',
                implode(', ', array_fill(0, count($tab['matrix_habitat']), '?')),
                implode(', ', array_fill(0, count($tab['acute_or_chronic']), '?')),
                $key
            );
            array_push($bindings, ...$tab['matrix_habitat'], ...$tab['acute_or_chronic']);
        }

        $row = (clone $query)->toBase()->reorder()->selectRaw(implode(', ', $selects), $bindings)->first();

        $counts = ['all' => (int) $row->all];

        foreach (array_keys(self::RESULT_TABS) as $key) {
            $counts[$key] = (int) $row->{$key};
        }

        return $counts;
    }

    public function countAll()
    {
        DatabaseEntity::where('code', 'ecotox.ecotox')->update([
            'last_update' => EcotoxFinal::max('updated_at'),
            'number_of_records' => EcotoxFinal::count(),
        ]);
        session()->flash('success', 'Database counts updated successfully');

        return redirect()->back();
    }

    /**
     * Query log id carried in the page links, accepted only when it is this module's own log of the current user.
     */
    private function ownQueryLogId(Request $request, string $databaseKey): ?int
    {
        $id = $request->input('query_log_id');
        if (! is_numeric($id)) {
            return null;
        }

        $userId = Auth::id();

        $found = QueryLog::where('id', (int) $id)
            ->where('database_key', $databaseKey)
            ->when($userId === null, fn ($q) => $q->whereNull('user_id'), fn ($q) => $q->where('user_id', $userId))
            ->value('id');

        return $found === null ? null : (int) $found;
    }
}

<?php

namespace App\Http\Controllers\Ecotox;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ecotox\EcotoxSubstanceSearchRequest;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\EcotoxComparativeTableConfig;
use App\Models\Ecotox\EcotoxComparativeTableInputValues;
use App\Models\Ecotox\EcotoxFinal;
use App\Models\Ecotox\EcotoxHarmonised;
use App\Models\Ecotox\EcotoxMainFinalChange;
use App\Models\Ecotox\EcotoxOriginal;
use App\Models\Susdat\Substance;
use App\Support\EcotoxNumberFormat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
     * Display a listing of the resource.
     */
    public function index()
    {
        //
        return redirect()->route('ecotox.home.index');
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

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
        $display = fn (mixed $value): mixed => is_float($value) ? EcotoxNumberFormat::stored($value) : ($value ?? 'N/A');
        $getValue = function ($field) use ($ecotoxOriginal, $ecotoxHarmonised, $ecotoxFinal, $display) {
            return [
                'original' => $display($ecotoxOriginal?->$field),
                'harmonised' => $display($ecotoxHarmonised?->$field),
                'final' => $display($ecotoxFinal?->$field),
            ];
        };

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
        $display = fn (mixed $value): mixed => is_float($value) ? EcotoxNumberFormat::stored($value) : ($value ?? 'N/A');
        $getValue = function ($field) use ($ecotoxOriginal, $ecotoxHarmonised, $ecotoxFinal, $display) {
            return [
                'original' => $display($ecotoxOriginal?->$field),
                'harmonised' => $display($ecotoxHarmonised?->$field),
                'final' => $display($ecotoxFinal?->$field),
                'final_input' => is_float($ecotoxFinal?->$field) ? EcotoxNumberFormat::csv($ecotoxFinal->$field) : ($ecotoxFinal?->$field ?? ''),
            ];
        };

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
                    'change_date' => $change->change_date ? $change->change_date->format('Y-m-d H:i:s') : 'N/A',
                    'user_name' => $change->user ? $change->user->getFormattedNameAttribute() : 'Unknown',
                    'change_old' => $change->change_old,
                    'change_new' => $change->change_new,
                    'change_type' => $change->change_type,
                ];
            });

        return response()->json($changes);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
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

        // Start with a base query with necessary relationships
        $resultsObjects = EcotoxFinal::with([
            'substance',
        ])->orderBy('ecotox_id', 'asc');

        // Apply substance filter (this is the primary filter)
        if (! empty($request->input('substances'))) {
            $substances = $request->input('substances');
            // Handle case when substances is a string (JSON)
            if (is_string($substances)) {
                $substances = json_decode($substances, true);
            }
            // Ensure substances is always an array
            if (! is_array($substances)) {
                $substances = [$substances];
            }
            $resultsObjects = $resultsObjects->whereIn('substance_id', $substances);
            $searchParameters['substances'] = Substance::whereIn('id', $substances)->pluck('name');
        } else {
            // If no substances specified, merge empty array to avoid errors
            $request->merge(['substances' => []]);
            // Return early as we require at least one substance
            session()->flash('info', 'Please select at least one substance to search.');

            return redirect()->route('ecotox.data.search.filter');
        }

        // Get the full request data for logging
        $main_request = $request->all();

        $tabCounts = $this->countResultTabs($resultsObjects);

        // Get total count from database entity
        $database_key = 'ecotox.ecotox';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        // Log the search once, on its first request; pages, tabs and sorting are the same search
        if (! $request->hasAny(['page', 'tab', 'sort'])) {
            $now = now();
            $bindings = $resultsObjects->getBindings();
            $sql = vsprintf(str_replace('?', "'%s'", $resultsObjects->toSql()), $bindings);

            try {
                QueryLog::insert([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => auth()->check() ? auth()->id() : null,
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
        }

        // Apply the compartment tab (legacy grouping); the counts above cover the whole search
        $requestedTab = $request->input('tab');
        $activeTab = is_string($requestedTab) && array_key_exists($requestedTab, self::RESULT_TABS) ? $requestedTab : 'all';

        if ($activeTab !== 'all') {
            $resultsObjects = $resultsObjects
                ->whereIn('matrix_habitat', self::RESULT_TABS[$activeTab]['matrix_habitat'])
                ->whereIn('acute_or_chronic', self::RESULT_TABS[$activeTab]['acute_or_chronic']);
        }

        // Apply sorting (#41). Only the columns listed here can be sorted on;
        // any other value falls back to the previous fixed order. The result
        // set is already narrowed to one substance, so no extra index is
        // needed. reorder() is required because the base query above sets an
        // order that would otherwise win.
        $sortableColumns = ['ecotox_id', 'scientific_name', 'concentration_value'];

        $sortColumn = in_array($request->input('sort'), $sortableColumns, true)
            ? $request->input('sort')
            : null;
        $sortDirection = $request->input('direction') === 'desc' ? 'desc' : 'asc';

        $resultsObjects = $resultsObjects->reorder();

        if ($sortColumn !== null) {
            // Both values come from the whitelist above, never from the request.
            // NULLS LAST keeps empty effect values out of the way in either
            // direction, which is the point of sorting by value at all.
            $resultsObjects = $resultsObjects
                ->orderByRaw(sprintf('%s %s NULLS LAST', $sortColumn, $sortDirection))
                ->orderBy('id', 'asc');
        } else {
            $resultsObjects = $resultsObjects->orderBy('id', 'asc');
        }

        // Apply pagination based on display option
        if ($request->input('displayOption') == 1) {
            // Use simple pagination
            $resultsObjects = $resultsObjects->simplePaginate(200)->withQueryString();
        } else {
            // Use cursor pagination
            $resultsObjects = $resultsObjects->paginate(200)->withQueryString();
        }

        // Return the view with results and metadata
        return view('ecotox.index', [
            'resultsObjects' => $resultsObjects,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => QueryLog::orderBy('id', 'desc')->first()->id ?? 0,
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
        ], $main_request);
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
}

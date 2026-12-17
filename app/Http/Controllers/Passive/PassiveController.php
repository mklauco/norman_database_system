<?php

namespace App\Http\Controllers\Passive;

use App\Http\Controllers\Controller;
use App\Http\Requests\Passive\SearchPassiveRequest;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Passive\PassiveDataCountry;
use App\Models\Passive\PassiveDataMatrix;
use App\Models\Passive\PassiveSamplingMain;
use App\Models\Susdat\Substance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PassiveController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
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
     * Display the specified resource with all metadata.
     */
    public function show(string $search, Request $request)
    {
        $passive = PassiveSamplingMain::with([
            'country',
            'substance',
            'organisation',
            'analyticalMethod',
        ])->findOrFail($search);

        $lookups = $this->resolveLookups($passive);

        return view('passive.show', compact('passive', 'request', 'lookups'));
    }

    /**
     * Resolve the lookup (data_*) tables referenced by the record and its analytical method to their names.
     *
     * @return array<string, string|null>
     */
    private function resolveLookups(PassiveSamplingMain $passive): array
    {
        $method = $passive->analyticalMethod;

        $references = [
            'precision' => ['passive_data_precision_coordinates', $passive->dpc_id],
            'proxy' => ['passive_data_proxy_pressures', $passive->dpr_id],
            'ds_precision' => ['passive_data_precision_coordinates', $passive->ds_dpc_id],
            'ds_proxy' => ['passive_data_proxy_pressures', $passive->ds_dpr_id],
            'matrix' => ['passive_data_matrix', $passive->matrix_id],
            'type_sampling' => ['passive_data_type_sampling', $passive->type_sampling_id],
            'passive_sampler' => ['passive_data_passive_sampler', $passive->passive_sampler_id],
            'sampler_type' => ['passive_data_sampler_type', $passive->sampler_type_id],
            'basin' => ['passive_data_basin_name', $passive->basin_name_id],
            'data_source_type' => ['passive_data_type_data_source', $passive->dts_id],
            'monitoring_type' => ['passive_data_type_monitoring', $passive->dtm_id],
            'concentration' => ['passive_data_ind_concentration', $passive->dic_id],
            'preparation' => ['passive_data_sample_preparation_method', $method?->dpm_id],
            'standardised' => ['passive_data_standardised_method', $method?->dsm_id],
            'protocol' => ['passive_data_protocols', $method?->dp_id],
        ];

        $lookups = [];
        foreach ($references as $key => [$table, $id]) {
            $lookups[$key] = null;
            if (! is_numeric($id) || (int) $id === 0) {
                continue;
            }
            $lookups[$key] = DB::table($table)->where('id', (int) $id)->value('name');
        }

        $lookups['country_other'] = filled($passive->country_other)
            ? PassiveDataCountry::where('abbreviation', $passive->country_other)->value('name')
            : null;

        return $lookups;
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
        $this->prefillFromOldInput($request, ['countrySearch', 'matrixSearch', 'substances'], ['year_from', 'year_to', 'displayOption']);

        $countryIds = PassiveSamplingMain::distinct('country_id')
            ->whereNotNull('country_id')
            ->pluck('country_id')
            ->toArray();

        // Get the country names in alphabetical order
        $countryList = PassiveDataCountry::whereIn('abbreviation', $countryIds)
            ->orderBy('name')
            ->pluck('name', 'abbreviation')
            ->toArray();

        // Get matrices that are actually used in the main table
        $matrixIds = PassiveSamplingMain::distinct('matrix_id')
            ->whereNotNull('matrix_id')
            ->pluck('matrix_id')
            ->toArray();

        // Get the matrix names in alphabetical order
        $matrixList = PassiveDataMatrix::whereIn('id', $matrixIds)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->toArray();

        return view('passive.filter', [
            'request' => $request,
            'countryList' => $countryList,
            // 'environmentTypeList'     => $environmentTypeList,
            // 'environmentCategoryList' => $environmentCategoryList,
            'matrixList' => $matrixList,
        ]);
    }

    /**
     * After a validation redirect, put the flashed input back into the request so the filter form is refilled; non-scalar items are dropped.
     *
     * @param  list<string>  $listFields
     * @param  list<string>  $scalarFields
     */
    private function prefillFromOldInput(Request $request, array $listFields, array $scalarFields): void
    {
        $prefill = [];

        foreach ($listFields as $field) {
            $old = old($field);

            if ($old === null) {
                continue;
            }

            if (is_string($old)) {
                $decoded = json_decode($old, true);
                $old = is_array($decoded) ? $decoded : [];
            }

            $prefill[$field] = is_array($old)
                ? array_values(array_map(
                    static fn (mixed $item): string => (string) $item,
                    array_filter($old, static fn (mixed $item): bool => is_string($item) || is_int($item) || is_float($item))
                ))
                : [];
        }

        foreach ($scalarFields as $field) {
            $old = old($field);

            if ($old !== null) {
                $prefill[$field] = is_string($old) || is_int($old) ? (string) $old : '';
            }
        }

        if ($prefill !== []) {
            $request->merge($prefill);
        }
    }

    public function search(SearchPassiveRequest $request)
    {

        // Define the input fields to process
        $searchFields = ['countrySearch', 'matrixSearch'];

        // Process each field with the same logic
        /*
        See more details at BioassayController.php method search()
        */
        foreach ($searchFields as $field) {
            ${$field} = $request->validated($field) ?? [];
        }
        $searchParameters = [];

        $resultsObjects = PassiveSamplingMain::with([
            'country',
            'substance',
        ]);

        // Apply country filter
        if (! empty($countrySearch)) {
            $resultsObjects = $resultsObjects->whereIn('country_id', $countrySearch); // TOTO JE ZLE !
            $searchParameters['countrySearch'] = PassiveDataCountry::whereIn('abbreviation', $countrySearch)->pluck('name');
        }

        // Apply matrix filter
        if (! empty($matrixSearch)) {
            $resultsObjects = $resultsObjects->whereIn('matrix_id', $matrixSearch);
            $searchParameters['matrixSearch'] = PassiveDataMatrix::whereIn('id', $matrixSearch)->pluck('name');
        }

        $substances = $request->validated('substances') ?? [];
        if (! empty($substances)) {
            $resultsObjects = $resultsObjects->whereIn('passive_sampling_main.substance_id', $substances);
            $searchParameters['substances'] = Substance::whereIn('id', $substances)->pluck('name');
        } else {
            // TASK fix this:
            $request->merge(['substances' => []]);
        }

        $main_request = $request->all();

        $database_key = 'passive';
        $resultsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records ?? 0;

        $queryLogId = null;
        if (! $request->has('page')) {
            $now = now();
            $bindings = $resultsObjects->getBindings();
            $sql = QueryLog::sqlWithBindings($resultsObjects);
            // try to find same SQL query in the QueryLog table with same total_count based on the query_hash
            $actual_count = QueryLog::where('query_hash', hash('sha256', $sql))->where('total_count', $resultsObjectsCount)->value('actual_count');

            try {
                $queryLogId = QueryLog::insertGetId([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => auth()->check() ? auth()->id() : null,
                    ...QueryLog::visitorColumns(),
                    'total_count' => $resultsObjectsCount,
                    'actual_count' => is_null($actual_count) ? null : $actual_count,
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
            $queryLogId = $this->ownQueryLogId($request, $database_key);
        }

        if ($request->displayOption == 1) {
            // use simple pagination
            $resultsObjects = $resultsObjects->orderBy('id', 'asc')
                ->simplePaginate(200)
                ->withQueryString();
        } else {
            // use cursor pagination
            $resultsObjects = $resultsObjects->orderBy('id', 'asc')
                ->paginate(200)
                ->withQueryString();
        }
        if ($queryLogId !== null) {
            $resultsObjects->appends(['query_log_id' => $queryLogId]);
        }

        // dd($main_request);

        return view('passive.index', [
            'resultsObjects' => $resultsObjects,
            'resultsObjectsCount' => $resultsObjectsCount,
            'query_log_id' => $queryLogId,
            'request' => $request,
            'searchParameters' => $searchParameters,
        ], $main_request);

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

    /**
     * Start direct CSV download for Passive sampling data (no queue needed due to small dataset)
     */
    public function startDownloadJob($query_log_id)
    {
        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to download the CSV file.');

            return back();
        }

        if (! QueryLog::isExportableBy($query_log_id, Auth::user(), 'passive')) {
            session()->flash('error', 'Only the user who ran this search can download it. Please run the search again.');

            return back();
        }

        try {
            // Get the query log record
            $queryLog = QueryLog::findOrFail($query_log_id);

            // Generate filename
            $filename = 'passive_export_uid_'.Auth::id().'_'.now()->format('YmdHis').'.csv';

            // Get request information for logging
            $ip = request()->ip();
            $userAgent = request()->userAgent();

            // Create an export download record for tracking
            $exportDownload = ExportDownload::create([
                'user_id' => Auth::id(),
                'filename' => $filename,
                'format' => 'csv',
                'ip_address' => $ip,
                'user_agent' => $userAgent,
                'database_key' => 'passive',
                'status' => 'processing',
                'started_at' => Carbon::now(),
            ]);

            // Associate with the query log
            $exportDownload->queryLogs()->attach($query_log_id);

            // Process the export directly (no queue needed for small dataset)
            $startTime = microtime(true);
            $directory = 'exports/passive';

            // Make sure the directory exists
            Storage::makeDirectory($directory);

            $path = Storage::path("{$directory}/{$filename}");
            $handle = fopen($path, 'w');

            if (! $handle) {
                throw new \Exception("Unable to open file for writing: {$path}");
            }

            // Write CSV headers
            $headers = [
                'ID',
                'Substance',
                'Country',
                'Matrix',
                'Organisation',
                'Station Name',
                'Sample Code',
                'Sampling Date',
                'Exposure Time (Days)',
                'Concentration Value',
                'Unit',
                'Export Date',
            ];
            fputcsv($handle, $headers);

            // Build the query from the query log
            $baseQuery = PassiveSamplingMain::with(['country', 'matrix', 'substance', 'organisation']);
            $content = json_decode($queryLog->content, true);
            $requestData = $content['request'] ?? [];

            // Process search fields to handle JSON strings properly
            $countrySearch = is_array($requestData['countrySearch'] ?? null)
              ? $requestData['countrySearch']
              : json_decode($requestData['countrySearch'] ?? '[]', true);

            $matrixSearch = is_array($requestData['matrixSearch'] ?? null)
              ? $requestData['matrixSearch']
              : json_decode($requestData['matrixSearch'] ?? '[]', true);

            // Apply the same filters as in the search method
            if (! empty($countrySearch)) {
                $baseQuery->whereIn('country_id', $countrySearch);
            }

            if (! empty($matrixSearch)) {
                $baseQuery->whereIn('matrix_id', $matrixSearch);
            }

            if (! empty($requestData['substances'])) {
                $baseQuery->whereIn('substance_id', $requestData['substances']);
            }

            // Process records in chunks to manage memory
            $totalExported = 0;
            $exportDate = Carbon::now()->format('Y-m-d H:i:s');

            $baseQuery->chunk(500, function ($records) use ($handle, $exportDate, &$totalExported) {
                foreach ($records as $record) {
                    $row = [
                        $record->id,
                        $record->substance->name ?? 'N/A',
                        $record->country->name ?? 'N/A',
                        $record->matrix ? $record->matrix->name : ($record->matrix_other ?? 'N/A'),
                        $record->organisation->org_name ?? 'N/A',
                        $record->station_name ?? 'N/A',
                        $record->sample_code ?? 'N/A',
                        $record->date_sampling_start_year ?
                          $record->date_sampling_start_year.'-'.
                          sprintf('%02d', $record->date_sampling_start_month).'-'.
                          sprintf('%02d', $record->date_sampling_start_day) : 'N/A',
                        $record->exposure_time_days ?? 'N/A',
                        $record->concentration_value ?? 'N/A',
                        $record->unit ?? 'N/A',
                        $exportDate,
                    ];
                    fputcsv($handle, $row);
                    $totalExported++;
                }
            });

            fclose($handle);

            // Get file size and processing time
            $fileSize = Storage::size("{$directory}/{$filename}");
            $formattedFileSize = $this->formatBytes($fileSize);
            $processingTime = round(microtime(true) - $startTime, 2);

            // Update the export download record with completion metrics
            $exportDownload->update([
                'status' => 'completed',
                'record_count' => $totalExported,
                'file_size_bytes' => $fileSize,
                'file_size_formatted' => $formattedFileSize,
                'processing_time_seconds' => $processingTime,
                'completed_at' => Carbon::now(),
            ]);

            Log::info("Passive export complete: {$totalExported} records exported in {$processingTime} seconds. File size: {$formattedFileSize}");

            // Redirect directly to download since processing is complete
            return redirect()->route('passive.csv.download', ['filename' => $filename]);

        } catch (\Exception $e) {
            Log::error('Passive export failed: '.$e->getMessage());

            // Update export download record if it exists
            if (isset($exportDownload)) {
                $exportDownload->update([
                    'status' => 'failed',
                    'message' => $e->getMessage(),
                    'completed_at' => Carbon::now(),
                ]);
            }

            session()->flash('error', 'Export failed: '.$e->getMessage());

            return back();
        }
    }

    /**
     * Download the generated CSV file
     */
    public function downloadCsv($filename)
    {
        abort_unless(ExportDownload::isDownloadableBy(Auth::user(), $filename, 'passive'), 404);

        $directory = 'exports/passive';
        $path = Storage::path("{$directory}/{$filename}");

        // Debug logging for file availability
        Log::info("Download request for: {$filename}", [
            'path' => $path,
            'exists' => file_exists($path),
            'directory_contents' => Storage::files($directory),
        ]);

        if (! file_exists($path)) {
            // Try to find similar files for debugging
            $similarFiles = collect(Storage::files($directory))
                ->filter(function ($file) use ($filename) {
                    $fileBasename = basename($file);
                    $requestBasename = basename($filename);

                    // Check if the filename pattern matches (same user and similar timestamp)
                    return str_contains($fileBasename, explode('_', $requestBasename)[3] ?? '') ||
                           str_contains($fileBasename, explode('_', $requestBasename)[2] ?? '');
                })
                ->values();

            Log::warning("File not found: {$filename}", [
                'path' => $path,
                'similar_files' => $similarFiles->toArray(),
                'user_id' => Auth::id(),
            ]);

            return response()->json([
                'error' => 'File not found',
                'message' => 'The requested CSV file does not exist. It may have expired or failed to generate.',
                'similar_files' => $similarFiles->map(function ($file) {
                    return basename($file);
                }),
            ], 404);
        }

        return response()->download($path, $filename, [
            'Content-Type' => 'text/csv',
        ]);
    }

    /**
     * Format bytes to human-readable file size
     */
    protected function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);

        $bytes /= (1 << (10 * $pow));

        return round($bytes, $precision).' '.$units[$pow];
    }
}

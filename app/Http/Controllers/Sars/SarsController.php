<?php

namespace App\Http\Controllers\Sars;

use App\Http\Controllers\Controller;
use App\Http\Requests\Sars\SearchSarsRequest;
use App\Http\Requests\Sars\UpdateSarsRequest;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Sars\SarsMain;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SarsController extends Controller
{
    //
    public function filter(Request $request)
    {
        $this->prefillFromOldInput($request, ['countrySearch', 'matrixSearch', 'laboratorySearch'], ['year_from', 'year_to', 'displayOption']);

        // extract distinct values of the country column from SarsMain model
        $countryList = SarsMain::distinct()
            ->orderBy('name_of_country')
            ->get(['name_of_country'])
            ->pluck('name_of_country')
            ->mapWithKeys(function ($item) {
                return [$item => $item];
            });
        $matrixList = SarsMain::distinct()
            ->orderBy('sample_matrix')
            ->get(['sample_matrix'])
            ->pluck('sample_matrix')
            ->mapWithKeys(function ($item) {
                return [$item => $item];
            });

        $laboratoryList = SarsMain::distinct()
            ->orderBy('data_provider')
            ->get(['data_provider'])
            ->pluck('data_provider')
            ->mapWithKeys(function ($item) {
                return [$item => $item];
            });

        return view('sars.filter', [
            'request' => $request,
            'countryList' => $countryList,
            'matrixList' => $matrixList,
            'laboratoryList' => $laboratoryList,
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

    public function search(SearchSarsRequest $request)
    {
        $validated = $request->validated();
        $countrySearch = $validated['countrySearch'] ?? null;
        $matrixSearch = $validated['matrixSearch'] ?? null;
        $laboratorySearch = $validated['laboratorySearch'] ?? null;

        $sarsObjects = SarsMain::query();

        $searchParameters = [];
        if (! empty($countrySearch)) {
            $sarsObjects = $sarsObjects->whereIn('name_of_country', $countrySearch);
            $searchParameters['countrySearch'] = $countrySearch;
        }

        if (! empty($matrixSearch)) {
            $sarsObjects = $sarsObjects->whereIn('sample_matrix', $matrixSearch);
            $searchParameters['matrixSearch'] = $matrixSearch;
        }

        if (! empty($laboratorySearch)) {
            $sarsObjects = $sarsObjects->whereIn('data_provider', $laboratorySearch);
            $searchParameters['laboratorySearch'] = $laboratorySearch;
        }

        if ($request->filled('year_from')) {
            $sarsObjects = $sarsObjects->where('sample_from_year', '>=', (int) $request->input('year_from'));
            $searchParameters['year_from'] = $request->input('year_from');
        }

        if ($request->filled('year_to')) {
            $sarsObjects = $sarsObjects->where('sample_from_year', '<=', (int) $request->input('year_to'));
            $searchParameters['year_to'] = $request->input('year_to');
        }

        $database_key = 'sars';
        $sarsObjectsCount = DatabaseEntity::where('code', $database_key)->first()->number_of_records;

        $main_request = [
            'countrySearch' => $countrySearch,
            'matrixSearch' => $matrixSearch,
            'laboratorySearch' => $laboratorySearch,
            'displayOption' => $request->input('displayOption'),
            'year_from' => $request->input('year_from'),
            'year_to' => $request->input('year_to'),
        ];

        $queryLogId = null;
        if (! $request->has('page')) {
            $now = now();
            $bindings = $sarsObjects->getBindings();
            $sql = QueryLog::sqlWithBindings($sarsObjects);
            // try to find same SQL query in the QueryLog table with same total_count based on the query_hash
            $actual_count = QueryLog::where('query_hash', hash('sha256', $sql))->where('total_count', $sarsObjectsCount)->value('actual_count');

            try {
                $queryLogId = QueryLog::insertGetId([
                    'content' => json_encode(['request' => $main_request, 'bindings' => $bindings]),
                    'query' => $sql,
                    'user_id' => Auth::check() ? Auth::id() : null,
                    ...QueryLog::visitorColumns(),
                    'total_count' => $sarsObjectsCount,
                    'actual_count' => is_null($actual_count) ? null : $actual_count,
                    'database_key' => $database_key,
                    'query_hash' => hash('sha256', $sql),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } catch (\Exception $e) {
                // dd($e, hash('sha256', $sql));
                session()->flash('error', 'An error occurred while processing your request.');
            }
        } else {
            $queryLogId = $this->ownQueryLogId($request, $database_key);
        }

        if ($request->displayOption == 1) {
            // use simple pagination
            $sarsObjects = $sarsObjects->orderBy('id', 'asc')
                ->simplePaginate(200)
                ->withQueryString();
        } else {
            // use cursor pagination
            $sarsObjects = $sarsObjects->orderBy('id', 'asc')
                ->paginate(200)
                ->withQueryString();
        }

        if ($queryLogId !== null) {
            $sarsObjects->appends(['query_log_id' => $queryLogId]);
        }

        return view('sars.index', [
            'sarsObjects' => $sarsObjects,
            'sarsObjectsCount' => $sarsObjectsCount,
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
     * Start direct CSV download for SARS data (no queue needed due to small dataset)
     */
    public function startDownloadJob($query_log_id)
    {
        if (! Auth::check()) {
            session()->flash('error', 'You must be logged in to download the CSV file.');

            return back();
        }

        if (! QueryLog::isExportableBy($query_log_id, Auth::user(), 'sars')) {
            session()->flash('error', 'Only the user who ran this search can download it. Please run the search again.');

            return back();
        }

        try {
            // Get the query log record
            $queryLog = QueryLog::findOrFail($query_log_id);

            // Generate filename
            $filename = 'sars_export_uid_'.Auth::id().'_'.now()->format('YmdHis').'.csv';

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
                'database_key' => 'sars',
                'status' => 'processing',
                'started_at' => Carbon::now(),
            ]);

            // Associate with the query log
            $exportDownload->queryLogs()->attach($query_log_id);

            // Process the export directly (no queue needed for small dataset)
            $startTime = microtime(true);
            $directory = 'exports/sars';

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
                'Sampling Date',
                'Gene 1',
                'Gene 2',
                'Ct Value',
                'Station Name',
                'Population Served',
                'People Positive',
                'Country',
                'Sample Matrix',
                'Data Provider',
                'Sample From Year',
                'Sample From Month',
                'Sample From Day',
                'Export Date',
            ];
            fputcsv($handle, $headers);

            // Build the query from the query log
            $baseQuery = SarsMain::query();
            $content = json_decode($queryLog->content, true);
            $requestData = $content['request'] ?? [];

            // Process search fields to handle JSON strings properly
            $countrySearch = is_array($requestData['countrySearch'] ?? null)
              ? $requestData['countrySearch']
              : json_decode($requestData['countrySearch'] ?? '[]', true);

            $matrixSearch = is_array($requestData['matrixSearch'] ?? null)
              ? $requestData['matrixSearch']
              : json_decode($requestData['matrixSearch'] ?? '[]', true);

            $laboratorySearch = is_array($requestData['laboratorySearch'] ?? null)
              ? $requestData['laboratorySearch']
              : json_decode($requestData['laboratorySearch'] ?? '[]', true);

            // Apply the same filters as in the search method
            if (! empty($countrySearch)) {
                $baseQuery->whereIn('name_of_country', $countrySearch);
            }

            if (! empty($matrixSearch)) {
                $baseQuery->whereIn('sample_matrix', $matrixSearch);
            }

            if (! empty($laboratorySearch)) {
                $baseQuery->whereIn('data_provider', $laboratorySearch);
            }

            if (! empty($requestData['year_from'])) {
                $baseQuery->where('sample_from_year', '>=', (int) $requestData['year_from']);
            }

            if (! empty($requestData['year_to'])) {
                $baseQuery->where('sample_from_year', '<=', (int) $requestData['year_to']);
            }

            // Process records in chunks to manage memory
            $totalExported = 0;
            $exportDate = Carbon::now()->format('Y-m-d H:i:s');

            $baseQuery->chunk(500, function ($records) use ($handle, $exportDate, &$totalExported) {
                foreach ($records as $record) {
                    $row = [
                        $record->id,
                        $record->sample_from_year.'-'.$record->sample_from_month.'-'.$record->sample_from_day,
                        $record->gene1,
                        $record->gene2,
                        $record->ct,
                        $record->station_name,
                        $record->population_served,
                        $record->people_positive,
                        $record->name_of_country,
                        $record->sample_matrix,
                        $record->data_provider,
                        $record->sample_from_year,
                        $record->sample_from_month,
                        $record->sample_from_day,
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

            Log::info("SARS export complete: {$totalExported} records exported in {$processingTime} seconds. File size: {$formattedFileSize}");

            // Redirect directly to download since processing is complete
            return redirect()->route('sars.csv.download', ['filename' => $filename]);

        } catch (\Exception $e) {
            Log::error('SARS export failed: '.$e->getMessage());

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
        abort_unless(ExportDownload::isDownloadableBy(Auth::user(), $filename, 'sars'), 404);

        $directory = 'exports/sars';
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
     * Display the specified resource.
     */
    public function show($id)
    {
        $sars = SarsMain::findOrFail($id);

        return view('sars.show', [
            'sars' => $sars,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        if (! auth()->check() ||
            ! (auth()->user()->hasRole('super_admin') ||
              auth()->user()->hasRole('admin') ||
              auth()->user()->hasRole('sars'))) {
            session()->flash('error', 'You do not have permission to edit SARS records.');

            return redirect()->route('sars.search.search');
        }

        $sars = SarsMain::findOrFail($id);

        return view('sars.edit', [
            'sars' => $sars,
        ]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateSarsRequest $request, $id)
    {
        $sars = SarsMain::findOrFail($id);

        $sars->update($request->validated());

        session()->flash('success', 'SARS record updated successfully.');

        return redirect()->route('sars.search.show', $sars->id);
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

<?php

declare(strict_types=1);

namespace App\Jobs\Empodat;

use App\Jobs\AbstractCsvExportJob;
use App\Mail\Empodat\CsvExportReady;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\Empodat\EmpodatMain;
use App\Models\List\QualityEmpodatAnalyticalMethods;
use App\Services\Empodat\EmpodatExportRow;
use App\Services\Empodat\EmpodatExportWriter;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class EmpodatCsvExportJob extends AbstractCsvExportJob
{
    /**
     * Optimized batch sizes for efficient processing of 95M rows
     */
    protected $initialBatchSize = 1000;

    protected $maxBatchSize = 5000;

    /**
     * Extended timeout for large datasets (95M rows)
     */
    protected $maxExecutionTime = 7200; // 2 hours for very large exports

    /**
     * Job timeout
     */
    public $timeout = 10800; // 3 hours

    /**
     * Threshold for using PostgreSQL COPY (rows count)
     * Above this, use COPY TO STDOUT for memory efficiency
     */
    protected int $copyThreshold = 100000;

    private const FETCH_SIZE = 5000;

    private ?EmpodatExportRow $rowBuilder = null;

    /**
     * Get the database key for this module
     */
    protected function getDatabaseKey(): string
    {
        return 'empodat';
    }

    /**
     * Get the storage directory for exports
     */
    protected function getStorageDirectory(): string
    {
        return 'exports/empodat';
    }

    /**
     * Unused: the parent's single-file handle() is replaced, and every matrix
     * group file gets its own three header rows from EmpodatExportLayouts.
     */
    protected function getHeaders(): array
    {
        return [];
    }

    /**
     * Get the mail class for notifications
     */
    protected function getMailClass(): string
    {
        return CsvExportReady::class;
    }

    /**
     * Build the base query for this module
     */
    protected function buildBaseQuery()
    {
        return EmpodatMain::query();
    }

    /**
     * Apply filters from the query log to the base query using optimized JOINs
     *
     * This method reconstructs the query filters using the same optimized approach
     * as the main search functionality
     */
    protected function applyQueryFilters($baseQuery, QueryLog $queryLog)
    {
        // Parse the content JSON to get the original request parameters
        $content = json_decode($queryLog->content, true);

        if (! is_array($content)) {
            Log::warning("Invalid query log content for ID {$queryLog->id}");

            return $baseQuery;
        }

        $request = $content['request'] ?? [];

        if (! is_array($request)) {
            Log::warning("Invalid request data in query log ID {$queryLog->id}");

            return $baseQuery;
        }

        // Handle ID range filters (most common case)
        if (! empty($request['id_from']) || ! empty($request['id_to'])) {
            if (! empty($request['id_from']) && ! empty($request['id_to'])) {
                $baseQuery->whereBetween('empodat_main.id', [$request['id_from'], $request['id_to']]);
            } elseif (! empty($request['id_from'])) {
                $baseQuery->where('empodat_main.id', '>=', $request['id_from']);
            } elseif (! empty($request['id_to'])) {
                $baseQuery->where('empodat_main.id', '<=', $request['id_to']);
            }
        }

        // Use optimized scope methods with JOINs instead of whereHas
        if (! empty($request['countrySearch']) && is_array($request['countrySearch'])) {
            $baseQuery->byCountries($request['countrySearch']);
        }

        if (! empty($request['matrixSearch']) && is_array($request['matrixSearch'])) {
            $baseQuery->byMatrices($request['matrixSearch']);
        }

        if (! empty($request['substances']) && is_array($request['substances'])) {
            $baseQuery->bySubstances($request['substances']);
        }

        if (! empty($request['normanRelevantOnly']) && $request['normanRelevantOnly']) {
            $baseQuery->normanRelevant();
        }

        if (! empty($request['concentrationIndicatorSearch']) && is_array($request['concentrationIndicatorSearch'])) {
            $baseQuery->byConcentrationIndicators($request['concentrationIndicatorSearch']);
        }

        if (! empty($request['year_from']) || ! empty($request['year_to'])) {
            $baseQuery->byYearRange($request['year_from'], $request['year_to']);
        }

        if (! empty($request['categoriesSearch']) && is_array($request['categoriesSearch'])) {
            $baseQuery->byCategories($request['categoriesSearch']);
        }

        if (! empty($request['sourceSearch']) && is_array($request['sourceSearch'])) {
            $baseQuery->bySources($request['sourceSearch']);
        }

        if ((! empty($request['typeDataSourcesSearch']) && is_array($request['typeDataSourcesSearch'])) ||
            (! empty($request['dataSourceLaboratorySearch']) && is_array($request['dataSourceLaboratorySearch'])) ||
            (! empty($request['dataSourceOrganisationSearch']) && is_array($request['dataSourceOrganisationSearch']))) {
            $baseQuery->byDataSourceFilters(
                $request['typeDataSourcesSearch'] ?? [],
                $request['dataSourceLaboratorySearch'] ?? [],
                $request['dataSourceOrganisationSearch'] ?? []
            );
        }

        if (! empty($request['analyticalMethodSearch']) && is_array($request['analyticalMethodSearch'])) {
            $baseQuery->byAnalyticalMethods($request['analyticalMethodSearch']);
        }

        if (! empty($request['qualityAnalyticalMethodsSearch']) && is_array($request['qualityAnalyticalMethodsSearch'])) {
            // Get the quality ratings collection like in the main search
            $ratings = QualityEmpodatAnalyticalMethods::whereIn('id', $request['qualityAnalyticalMethodsSearch'])->get();
            $baseQuery->byQualityRatings($ratings);
        }

        if (! empty($request['fileSearch']) && is_array($request['fileSearch'])) {
            $baseQuery->byFiles($request['fileSearch']);
        }

        return $baseQuery;
    }

    /**
     * Rows of a batch of IDs for the small export path.
     *
     * @param  list<int|string>  $idBatch
     * @return list<object>
     */
    protected function getRecordsBatch(array $idBatch): array
    {
        $ids = implode(',', array_map('intval', $idBatch));

        return DB::select($this->rowBuilder()->sql("SELECT * FROM empodat_main WHERE id IN ({$ids})"));
    }

    /**
     * @return list<string>
     */
    protected function formatRecord($record, string $exportDate): array
    {
        return $this->rowBuilder()->values((array) $record);
    }

    /**
     * @param  EmpodatExportWriter  $handle  passed through the parent's processRecords()
     */
    protected function processIdBatch(array $idBatch, $handle, string $exportDate): int
    {
        $exported = 0;

        foreach ($this->getRecordsBatch($idBatch) as $record) {
            $handle->add($this->rowBuilder()->group((array) $record), $this->formatRecord($record, $exportDate));
            $exported++;
        }

        return $exported;
    }

    private function rowBuilder(): EmpodatExportRow
    {
        return $this->rowBuilder ??= new EmpodatExportRow;
    }

    /**
     * Stream the large export over a PostgreSQL server-side cursor, so PHP
     * memory stays bounded. The already-filtered SELECT stored on the
     * QueryLog is wrapped as a subquery, which preserves every join and
     * predicate of the original search (including those of scopes such as
     * byUserPermissions). It is logged before pagination, so it has no LIMIT
     * and no ORDER BY.
     *
     * @return int Number of records exported
     */
    private function streamWithCursor(QueryLog $queryLog, EmpodatExportWriter $writer): int
    {
        $selectSql = $this->rowBuilder()->sql($queryLog->query);
        $pdo = DB::connection('pgsql')->getPdo();
        $cursorName = 'empodat_export_cursor_'.bin2hex(random_bytes(8));
        $fetchSize = self::FETCH_SIZE;

        $cursorOpen = false;
        $inTransaction = false;

        try {
            $pdo->beginTransaction();
            $inTransaction = true;

            $pdo->exec("DECLARE {$cursorName} NO SCROLL CURSOR FOR {$selectSql}");
            $cursorOpen = true;

            while (true) {
                $stmt = $pdo->query("FETCH FORWARD {$fetchSize} FROM {$cursorName}");
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);
                $stmt->closeCursor();

                if (empty($rows)) {
                    break;
                }

                foreach ($rows as $row) {
                    $writer->add($this->rowBuilder()->group($row), $this->rowBuilder()->values($row));
                }

                unset($rows, $stmt);
            }

            $pdo->exec("CLOSE {$cursorName}");
            $cursorOpen = false;

            $pdo->commit();
            $inTransaction = false;

            return $writer->records();
        } catch (\Throwable $e) {
            if ($cursorOpen) {
                try {
                    $pdo->exec("CLOSE {$cursorName}");
                } catch (\Throwable $closeEx) {
                    Log::warning('Failed to CLOSE cursor on error path: '.$closeEx->getMessage());
                }
            }

            if ($inTransaction) {
                try {
                    $pdo->rollBack();
                } catch (\Throwable $rollbackEx) {
                    Log::warning('Failed to rollback transaction on error path: '.$rollbackEx->getMessage());
                }
            }

            throw $e;
        }
    }

    /**
     * Check if this export should use the server-side cursor.
     *
     * The cursor path wraps QueryLog::query as a subquery, so it requires that
     * stored SQL to exist. If it doesn't, fall back to the per-ID path
     * (extractIds → getRecordsBatch), which can rebuild the filter from the
     * logged request payload.
     */
    public function shouldUseCopyExport(QueryLog $queryLog): bool
    {
        $rowCount = $queryLog->actual_count ?? 0;

        return $rowCount >= $this->copyThreshold && ! empty($queryLog->query);
    }

    /**
     * Both export paths write through EmpodatExportWriter, which produces one
     * CSV, or a ZIP with one CSV per matrix group, so the parent's single-file
     * handling does not apply.
     */
    public function handle(): void
    {
        // Disable debugbar and query log to prevent memory issues
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();

        $queryLog = QueryLog::find($this->queryLogId);
        $useCursor = $queryLog !== null && $this->shouldUseCopyExport($queryLog);

        ini_set('memory_limit', $useCursor ? '512M' : '2G');
        set_time_limit($this->maxExecutionTime);

        $filename = $this->generateFilename();
        $this->filename = $filename;
        $messageContent = $this->initializeMessageContent($filename);

        $this->restoreRegisteredFilename($filename);
        $exportDownload = $this->markExportProcessing(
            $filename,
            $useCursor ? 'Using PostgreSQL COPY for large dataset export' : null,
        );

        $writer = null;

        try {
            $startTime = microtime(true);
            $directory = $this->getStorageDirectory();

            Storage::makeDirectory($directory);

            $writer = new EmpodatExportWriter(Storage::path($directory), $filename);
            $writer->discard();

            $queryLog = QueryLog::findOrFail($this->queryLogId);

            Log::info("Starting export for {$this->getDatabaseKey()}", [
                'query_log_id' => $queryLog->id,
                'estimated_rows' => $queryLog->actual_count,
                'server_side_cursor' => $useCursor,
            ]);

            $totalExported = $useCursor
                ? $this->streamWithCursor($queryLog, $writer)
                : $this->processRecords($queryLog, $writer);

            $finalName = $writer->finish();

            $fileSize = Storage::size("{$directory}/{$finalName}");
            $formattedFileSize = $this->formatBytes($fileSize);
            $processingTime = round(microtime(true) - $startTime, 2);

            $exportDownload->update([
                'filename' => $finalName,
                'format' => pathinfo($finalName, PATHINFO_EXTENSION),
                'status' => 'completed',
                'record_count' => $totalExported,
                'file_size_bytes' => $fileSize,
                'file_size_formatted' => $formattedFileSize,
                'processing_time_seconds' => $processingTime,
                'completed_at' => Carbon::now(),
            ]);

            $messageContent['filename'] = $finalName;
            $messageContent['download_link'] = route('csv.download', ['filename' => $finalName]);
            $messageContent['total_records'] = $totalExported;
            $messageContent['processing_time'] = $processingTime;
            $messageContent['file_size'] = $formattedFileSize;

            Log::info("{$this->getDatabaseKey()} export complete: {$totalExported} records exported in {$processingTime} seconds. File size: {$formattedFileSize}");
        } catch (\Throwable $e) {
            Log::error("{$this->getDatabaseKey()} export failed: ".$e->getMessage().' at line '.$e->getLine().' in '.$e->getFile());

            $writer?->discard();

            $messageContent['export_failed'] = true;
            $messageContent['error'] = $e->getMessage();

            $updateData = [
                'status' => 'failed',
                'message' => $e->getMessage(),
                'completed_at' => Carbon::now(),
            ];

            // Calculate processing time using raw DB value to avoid timezone accessor
            $startedAtRaw = $exportDownload->getRawOriginal('started_at');
            if ($startedAtRaw) {
                $updateData['processing_time_seconds'] = Carbon::parse($startedAtRaw)->diffInSeconds(Carbon::now());
            }

            $exportDownload->update($updateData);
        }

        $this->sendNotificationEmail($messageContent);
    }

    /**
     * A job killed by the worker (timeout) never reaches the cleanup in
     * handle(), so the part files are removed here.
     */
    public function failed($exception)
    {
        if ($this->filename) {
            try {
                (new EmpodatExportWriter(Storage::path($this->getStorageDirectory()), $this->filename))->discard();
            } catch (\Throwable $e) {
                Log::warning('Failed to remove export files: '.$e->getMessage());
            }
        }

        parent::failed($exception);
    }

    /**
     * A run that already renamed its row to the ZIP name and is executed again
     * gets the registered `.csv` name back, so the row is found and reused.
     */
    private function restoreRegisteredFilename(string $filename): void
    {
        ExportDownload::where('filename', EmpodatExportWriter::zipName($filename))
            ->where('user_id', $this->user->id)
            ->update(['filename' => $filename, 'format' => 'csv']);
    }
}

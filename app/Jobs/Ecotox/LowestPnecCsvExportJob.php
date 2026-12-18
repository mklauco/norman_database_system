<?php

declare(strict_types=1);

namespace App\Jobs\Ecotox;

use App\Http\Controllers\Ecotox\LowestPNECController;
use App\Mail\Ecotox\LowestPnecCsvReady;
use App\Models\Backend\ExportDownload;
use App\Models\User;
use App\Services\Ecotox\LowestPnecCsvWriter;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Writes the Lowest PNEC CSV of more than LowestPNECController::DIRECT_EXPORT_LIMIT rows to storage/app/exports/ecotox,
 * completes the export_downloads row and e-mails the owner the download link.
 */
class LowestPnecCsvExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 7200;

    public int $tries = 1;

    /**
     * @param  array{sus_id: string, substance_name: string, cas_number: string, exp_pred: string}  $filters
     */
    public function __construct(public ExportDownload $exportDownload, public User $user, public array $filters)
    {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        if (class_exists(\Laravel\Telescope\Telescope::class)) {
            \Laravel\Telescope\Telescope::stopRecording();
        }
        if (app()->bound('debugbar')) {
            app('debugbar')->disable();
        }
        DB::disableQueryLog();
        ini_set('memory_limit', '1G');
        set_time_limit(0);

        $startTime = microtime(true);
        $this->exportDownload->update([
            'status' => ExportDownload::STATUS_PROCESSING,
            'started_at' => Carbon::now(),
            'completed_at' => null,
            'message' => null,
        ]);
        $filename = basename((string) $this->exportDownload->filename);
        $path = LowestPnecCsvWriter::DIRECTORY.'/'.$filename;
        $handle = null;

        try {
            Auth::setUser($this->user);
            Storage::makeDirectory(LowestPnecCsvWriter::DIRECTORY);

            $handle = fopen(Storage::path($path), 'w');
            if ($handle === false) {
                throw new \RuntimeException('Unable to open the export file for writing.');
            }

            $query = app(LowestPNECController::class)->exportQuery($this->filters);
            $result = (new LowestPnecCsvWriter)->write($handle, $query, LowestPnecCsvWriter::matricesFor($this->user));
            fclose($handle);
            $handle = null;

            $size = (int) Storage::size($path);
            $formatted = $this->formatBytes($size);
            $seconds = round(microtime(true) - $startTime, 2);

            $this->exportDownload->update([
                'status' => 'completed',
                'record_count' => $result['rows'],
                'file_size_bytes' => $size,
                'file_size_formatted' => $formatted,
                'processing_time_seconds' => $seconds,
                'completed_at' => Carbon::now(),
            ]);

            $this->notify([
                'filename' => $filename,
                'download_link' => route('ecotox.lowestpnec.csv.download', $this->exportDownload),
                'total_records' => $result['rows'],
                'processing_time' => $seconds,
                'file_size' => $formatted,
            ]);
        } catch (Throwable $e) {
            if (is_resource($handle)) {
                fclose($handle);
            }
            Storage::delete($path);
            $this->markFailed($e);
        }
    }

    public function failed(Throwable $exception): void
    {
        $this->markFailed($exception);
    }

    private function markFailed(Throwable $e): void
    {
        Log::error('Lowest PNEC export job failed: '.$e->getMessage());

        $this->exportDownload->update([
            'status' => 'failed',
            'message' => mb_substr($e->getMessage(), 0, 500),
            'completed_at' => Carbon::now(),
        ]);

        $this->notify(['filename' => (string) $this->exportDownload->filename, 'export_failed' => true, 'error' => $e->getMessage()]);
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function notify(array $content): void
    {
        try {
            Mail::to($this->user->email)->send(new LowestPnecCsvReady($content + ['user' => trim((string) $this->user->full_name) !== '' ? $this->user->full_name : $this->user->email]));
        } catch (Throwable $e) {
            Log::error('Lowest PNEC export e-mail failed: '.$e->getMessage());
        }
    }

    private function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = min((int) floor(($bytes > 0 ? log($bytes) : 0) / log(1024)), count($units) - 1);

        return round($bytes / (1 << (10 * $pow)), 2).' '.$units[$pow];
    }
}

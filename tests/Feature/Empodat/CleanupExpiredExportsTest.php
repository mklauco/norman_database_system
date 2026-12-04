<?php

declare(strict_types=1);

namespace Tests\Feature\Empodat;

use App\Models\Backend\ExportDownload;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Verifies the retention policy logic of `exports:cleanup` against a
 * sandboxed temporary storage directory and a freshly migrated database.
 */
class CleanupExpiredExportsTest extends TestCase
{
    use RefreshDatabase;

    private string $tempStorage = '';

    private string $exportsDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempStorage = sys_get_temp_dir().'/exports_cleanup_test_'.bin2hex(random_bytes(6));
        $this->exportsDir = $this->tempStorage.'/app/exports/empodat';
        mkdir($this->exportsDir, 0775, true);
        $this->app->useStoragePath($this->tempStorage);
    }

    protected function tearDown(): void
    {
        if ($this->tempStorage !== '' && is_dir($this->tempStorage)) {
            File::deleteDirectory($this->tempStorage);
        }

        parent::tearDown();
    }

    public function test_dry_run_does_not_delete_anything(): void
    {
        $oldFile = $this->writeFile('old.csv', '...', age: 48 * 3600);
        $newFile = $this->writeFile('new.csv', '...', age: 1 * 3600);

        $this->artisan('exports:cleanup', ['--hours' => 24, '--dry-run' => true])
            ->assertExitCode(0);

        $this->assertFileExists($oldFile, 'Dry-run must not delete anything');
        $this->assertFileExists($newFile);
    }

    public function test_files_older_than_window_are_deleted(): void
    {
        $oldFile = $this->writeFile('old.csv', 'old content', age: 48 * 3600);
        $newFile = $this->writeFile('new.csv', 'new content', age: 1 * 3600);

        $this->artisan('exports:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $this->assertFileDoesNotExist($oldFile, 'File older than 24h must be deleted');
        $this->assertFileExists($newFile, 'File within window must remain');
    }

    public function test_export_download_row_is_marked_when_file_deleted(): void
    {
        $filename = 'test_export_'.bin2hex(random_bytes(4)).'.csv';
        $this->writeFile($filename, 'data', age: 48 * 3600);

        $created = ExportDownload::create([
            'user_id' => null,
            'filename' => $filename,
            'format' => 'csv',
            'database_key' => 'empodat',
            'status' => 'completed',
            'file_size_bytes' => 1234,
            'file_size_formatted' => '1.2 KB',
        ]);
        $rowId = $created->id;

        $this->artisan('exports:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $row = ExportDownload::findOrFail($rowId);
        $this->assertNull($row->file_size_bytes, 'file_size_bytes should be cleared');
        $this->assertNull($row->file_size_formatted, 'file_size_formatted should be cleared');
        $this->assertSame('completed', $row->status, 'status must be preserved for history');
        $this->assertStringContainsString('24h retention', (string) $row->message);
    }

    public function test_orphan_file_is_deleted_with_no_db_update(): void
    {
        $filename = 'orphan_'.bin2hex(random_bytes(4)).'.csv';
        $path = $this->writeFile($filename, 'orphan', age: 48 * 3600);

        $this->artisan('exports:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $this->assertFileDoesNotExist($path);
        $this->assertFalse(
            ExportDownload::where('filename', $filename)->exists(),
            'No phantom row should be created'
        );
    }

    public function test_reconcile_marks_db_rows_whose_files_are_missing(): void
    {
        $filename = 'reconcile_'.bin2hex(random_bytes(4)).'.csv';

        $created = ExportDownload::create([
            'user_id' => null,
            'filename' => $filename,
            'format' => 'csv',
            'database_key' => 'empodat',
            'status' => 'completed',
            'file_size_bytes' => 5000,
            'file_size_formatted' => '4.9 KB',
        ]);
        $rowId = $created->id;

        $this->artisan('exports:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $row = ExportDownload::findOrFail($rowId);
        $this->assertNull($row->file_size_bytes, 'reconcile must clear file_size_bytes');
        $this->assertNull($row->file_size_formatted);
        $this->assertSame('completed', $row->status, 'status must be preserved for history');
        $this->assertStringContainsString(
            'no longer available',
            (string) $row->message,
            'reconcile message should distinguish from retention deletion'
        );
    }

    public function test_reconcile_leaves_rows_alone_when_file_still_exists(): void
    {
        $filename = 'present_'.bin2hex(random_bytes(4)).'.csv';
        // Recent file (within retention) inside sandbox; reconcile glob will find it.
        $this->writeFile($filename, 'still here', age: 60);

        $created = ExportDownload::create([
            'user_id' => null,
            'filename' => $filename,
            'format' => 'csv',
            'database_key' => 'empodat',
            'status' => 'completed',
            'file_size_bytes' => 10,
            'file_size_formatted' => '10 B',
        ]);
        $rowId = $created->id;

        $this->artisan('exports:cleanup', ['--hours' => 24])
            ->assertExitCode(0);

        $row = ExportDownload::findOrFail($rowId);
        $this->assertSame(10, $row->file_size_bytes, 'row must be untouched when file still on disk');
    }

    public function test_invalid_hours_returns_failure(): void
    {
        $this->artisan('exports:cleanup', ['--hours' => 0])
            ->assertExitCode(1);
    }

    private function writeFile(string $name, string $content, int $age): string
    {
        $path = $this->exportsDir.'/'.$name;
        file_put_contents($path, $content);
        $mtime = time() - $age;
        touch($path, $mtime);

        return $path;
    }
}

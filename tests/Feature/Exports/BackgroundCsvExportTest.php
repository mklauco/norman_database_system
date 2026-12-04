<?php

declare(strict_types=1);

namespace Tests\Feature\Exports;

use App\Jobs\Ecotox\LowestPnecCsvExportJob;
use App\Mail\Ecotox\LowestPnecCsvReady;
use App\Mail\Empodat\CsvExportReady as EmpodatCsvExportReady;
use App\Mail\EmpodatSuspect\CsvExportReady as EmpodatSuspectCsvExportReady;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Ecotox\LowestPNEC;
use App\Models\Susdat\Substance;
use App\Models\User;
use App\Services\Ecotox\LowestPnecCsvWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Proof that the background CSV exports (EMPODAT, EMPODAT Suspect, Ecotox Lowest PNEC) still work for the user:
 * click, job, file, ready e-mail and download. All files go to the faked local disk.
 */
class BackgroundCsvExportTest extends TestCase
{
    use RefreshDatabase;

    private const TRICKY_VALUE = "He said \"hi\", then\nleft";

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Mail::fake();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function sharedEngineModules(): array
    {
        return [
            'empodat' => ['empodat'],
            'empodat suspect' => ['empodat_suspect'],
        ];
    }

    // ---------------------------------------------------------------- EMPODAT and EMPODAT Suspect

    #[DataProvider('sharedEngineModules')]
    public function test_click_download_csv_creates_file_record_and_ready_mail(string $module): void
    {
        $user = $this->openModule($module);
        $queryLog = $this->seedModule($module, $user);

        $this->actingAs($user)->from('/back')
            ->get(route($this->config($module)['start_route'], $queryLog->id))
            ->assertRedirect('/back')
            ->assertSessionHas('success');

        $this->assertSame(1, ExportDownload::count());
        $export = ExportDownload::firstOrFail();
        $this->assertSame('completed', $export->status);
        $this->assertSame(3, $export->record_count);
        $this->assertSame($module, $export->database_key);
        $this->assertSame($user->id, $export->user_id);
        $this->assertGreaterThan(0, $export->file_size_bytes);
        $this->assertTrue($export->queryLogs()->whereKey($queryLog->id)->exists());

        $path = $this->config($module)['directory'].'/'.$export->filename;
        Storage::disk('local')->assertExists($path);

        $content = Storage::disk('local')->get($path);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = $this->parseCsv($content);
        $header = array_shift($rows);
        $this->assertCount($this->config($module)['header_count'], $header);
        $this->assertSame($this->config($module)['first_columns'], array_slice($header, 0, count($this->config($module)['first_columns'])));
        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertCount(count($header), $row);
        }
        $this->assertSame(['1', '2', '3'], array_map(fn (array $row): string => $row[0], $rows));

        if ($module === 'empodat_suspect') {
            $this->assertSame(['NS10001', 'Alpha'], array_slice($rows[0], 1, 2));
            $this->assertSame(['NS10002', 'Bravo'], array_slice($rows[1], 1, 2));
            $this->assertSame(['NS10003', 'Charlie'], array_slice($rows[2], 1, 2));
        } else {
            $this->assertSame(['10', 'Alpha'], [$rows[0][10], $rows[0][11]]);
            $this->assertSame(['11', 'Bravo'], [$rows[1][10], $rows[1][11]]);
            $this->assertSame(['12', 'Charlie'], [$rows[2][10], $rows[2][11]]);
        }

        Mail::assertQueued(
            $this->config($module)['mail'],
            fn ($mail): bool => $mail->hasTo($user->email)
                && $mail->messageContent['total_records'] === 3
                && $mail->messageContent['export_failed'] === false
                && str_contains($mail->messageContent['download_link'], $export->filename)
        );
    }

    #[DataProvider('sharedEngineModules')]
    public function test_csv_special_characters_survive_the_round_trip(string $module): void
    {
        $user = $this->openModule($module);
        $queryLog = $this->seedModule($module, $user);

        $this->actingAs($user)->get(route($this->config($module)['start_route'], $queryLog->id));

        $export = ExportDownload::firstOrFail();
        $content = Storage::disk('local')->get($this->config($module)['directory'].'/'.$export->filename);
        $rows = $this->parseCsv($content);
        $header = array_shift($rows);

        $column = array_search($this->config($module)['tricky_column'], $header, true);
        $this->assertIsInt($column);
        $this->assertSame(self::TRICKY_VALUE, $rows[0][$column]);
        $this->assertCount(count($header), $rows[0]);
    }

    #[DataProvider('sharedEngineModules')]
    public function test_download_route_returns_the_stored_file(string $module): void
    {
        $user = $this->openModule($module);
        $queryLog = $this->seedModule($module, $user);
        $this->actingAs($user)->get(route($this->config($module)['start_route'], $queryLog->id));
        $export = ExportDownload::firstOrFail();

        $response = $this->actingAs($user)->get(route($this->config($module)['download_route'], $export->filename));

        $response->assertOk()->assertDownload($export->filename);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertSame(
            Storage::disk('local')->get($this->config($module)['directory'].'/'.$export->filename),
            file_get_contents($response->getFile()->getPathname())
        );
    }

    #[DataProvider('sharedEngineModules')]
    public function test_unknown_filename_returns_404_json(string $module): void
    {
        $user = $this->openModule($module);

        $this->actingAs($user)
            ->getJson(route($this->config($module)['download_route'], 'does_not_exist.csv'))
            ->assertNotFound()
            ->assertJsonStructure(['error']);
    }

    #[DataProvider('sharedEngineModules')]
    public function test_guest_click_download_csv_is_refused(string $module): void
    {
        $owner = $this->openModule($module);
        $queryLog = $this->seedModule($module, $owner);

        $this->from('/back')
            ->get(route($this->config($module)['start_route'], $queryLog->id))
            ->assertRedirect('/back')
            ->assertSessionHas('error');

        $this->assertSame(0, ExportDownload::count());
        Mail::assertNothingQueued();
    }

    #[DataProvider('sharedEngineModules')]
    public function test_failed_job_marks_download_failed_and_queues_failure_mail(string $module): void
    {
        $user = $this->openModule($module);
        $queryLog = $this->seedModule($module, $user);
        $filename = 'blocked_export.csv';

        // A directory where the file should be written makes fopen() fail without any database error.
        Storage::disk('local')->makeDirectory($this->config($module)['directory'].'/'.$filename);

        $jobClass = $this->config($module)['job'];
        (new $jobClass($queryLog->id, $user, $filename))->handle();

        $export = ExportDownload::where('filename', $filename)->firstOrFail();
        $this->assertSame('failed', $export->status);
        $this->assertNotEmpty($export->message);

        Mail::assertQueued(
            $this->config($module)['mail'],
            fn ($mail): bool => $mail->hasTo($user->email) && $mail->messageContent['export_failed'] === true
        );
    }

    // ---------------------------------------------------------------- EMPODAT Suspect guards

    public function test_suspect_unfiltered_query_is_refused_without_job(): void
    {
        $user = $this->openModule('empodat_suspect');
        $queryLog = $this->seedModule('empodat_suspect', $user);
        $queryLog->update(['content' => json_encode(['request' => [], 'bindings' => []])]);

        $this->actingAs($user)->from('/back')
            ->get(route('empodat_suspect.search.download', $queryLog->id))
            ->assertRedirect('/back')
            ->assertSessionHas('error');

        $this->assertSame(0, ExportDownload::count());
        Mail::assertNothingQueued();
    }

    public function test_suspect_over_the_record_limit_is_refused_without_job(): void
    {
        $user = $this->openModule('empodat_suspect');
        $queryLog = $this->seedModule('empodat_suspect', $user);
        $queryLog->update(['actual_count' => 700001]);

        $this->actingAs($user)->from('/back')
            ->get(route('empodat_suspect.search.download', $queryLog->id))
            ->assertRedirect('/back')
            ->assertSessionHas('error');

        $this->assertStringContainsString('maximum download limit', (string) session('error'));
        $this->assertSame(0, ExportDownload::count());
        Mail::assertNothingQueued();
    }

    public function test_suspect_unknown_query_log_is_refused_without_job(): void
    {
        $user = $this->openModule('empodat_suspect');

        $this->actingAs($user)->from('/back')
            ->get(route('empodat_suspect.search.download', 999999))
            ->assertRedirect('/back')
            ->assertSessionHas('error');

        $this->assertSame(0, ExportDownload::count());
        Mail::assertNothingQueued();
    }

    // ---------------------------------------------------------------- Ecotox Lowest PNEC

    public function test_pnec_small_export_streams_the_csv_and_completes_the_record(): void
    {
        $user = $this->openModule('ecotox');
        $this->seedEcotoxRows($user);

        $response = $this->actingAs($user)->post(route('ecotox.lowestpnec.csv.export'), [
            'sus_id' => '', 'substance_name' => '', 'cas_number' => '', 'exp_pred' => '',
        ]);

        $response->assertOk()->assertDownload();
        $rows = $this->parseCsv($response->streamedContent());
        $header = array_shift($rows);

        $this->assertSame(['Norman SusDat ID', 'Substance', 'CAS No.'], array_slice($header, 0, 3));
        $this->assertCount(52, $header);
        $this->assertCount(3, $rows);
        $this->assertSame(['NS00000060', 'Alpha', '50-00-0'], array_slice($rows[0], 0, 3));
        $this->assertSame(['NS00000061', 'Bravo', '51-00-0'], array_slice($rows[1], 0, 3));
        $this->assertSame(['NS00000062', 'Charlie', '52-00-0'], array_slice($rows[2], 0, 3));

        $export = ExportDownload::firstOrFail();
        $this->assertSame('completed', $export->status);
        $this->assertSame(3, $export->record_count);
        $this->assertSame('ecotox.pnec', $export->database_key);
        $this->assertSame($user->id, $export->user_id);
    }

    public function test_pnec_background_job_writes_file_mails_link_and_owner_downloads_it(): void
    {
        $user = $this->openModule('ecotox');
        $this->seedEcotoxRows($user);
        $export = $this->makePnecExport($user, 'processing');

        (new LowestPnecCsvExportJob($export, $user, ['sus_id' => '', 'substance_name' => '', 'cas_number' => '', 'exp_pred' => '']))->handle();

        $export->refresh();
        $this->assertSame('completed', $export->status);
        $this->assertSame(3, $export->record_count);
        $this->assertGreaterThan(0, $export->file_size_bytes);
        Storage::disk('local')->assertExists('exports/ecotox/'.$export->filename);

        Mail::assertQueued(
            LowestPnecCsvReady::class,
            fn ($mail): bool => $mail->hasTo($user->email)
                && $mail->messageContent['total_records'] === 3
                && $mail->messageContent['download_link'] === route('ecotox.lowestpnec.csv.download', $export)
        );

        $response = $this->actingAs($user)->get(route('ecotox.lowestpnec.csv.download', $export));
        $response->assertOk()->assertDownload($export->filename);
        $rows = $this->parseCsv($response->streamedContent());
        array_shift($rows);
        $this->assertCount(3, $rows);
        $this->assertSame(['NS00000060', 'Alpha', '50-00-0'], array_slice($rows[0], 0, 3));
    }

    public function test_pnec_download_is_404_for_another_user(): void
    {
        $owner = $this->openModule('ecotox');
        $export = $this->makePnecExport($owner, 'completed');
        Storage::disk('local')->put('exports/ecotox/'.$export->filename, "a,b\n1,2\n");

        $this->actingAs(User::factory()->create())
            ->get(route('ecotox.lowestpnec.csv.download', $export))
            ->assertNotFound();

        $this->actingAs($owner)
            ->get(route('ecotox.lowestpnec.csv.download', $export))
            ->assertOk();
    }

    public function test_pnec_download_redirects_guest_to_login(): void
    {
        $owner = $this->openModule('ecotox');
        $export = $this->makePnecExport($owner, 'completed');
        Storage::disk('local')->put('exports/ecotox/'.$export->filename, "a,b\n1,2\n");

        $this->get(route('ecotox.lowestpnec.csv.download', $export))
            ->assertRedirect(route('login'));
    }

    public function test_pnec_guest_export_redirects_to_login(): void
    {
        $this->openModule('ecotox');

        $this->post(route('ecotox.lowestpnec.csv.export'), [])
            ->assertRedirect(route('login'));

        $this->assertSame(0, ExportDownload::count());
    }

    public function test_pnec_failed_job_marks_download_failed_and_queues_failure_mail(): void
    {
        $user = $this->openModule('ecotox');
        $this->seedEcotoxRows($user);
        $export = $this->makePnecExport($user, 'processing');

        Storage::disk('local')->makeDirectory('exports/ecotox/'.$export->filename);

        (new LowestPnecCsvExportJob($export, $user, ['sus_id' => '', 'substance_name' => '', 'cas_number' => '', 'exp_pred' => '']))->handle();

        $export->refresh();
        $this->assertSame('failed', $export->status);
        $this->assertNotEmpty($export->message);

        Mail::assertQueued(
            LowestPnecCsvReady::class,
            fn ($mail): bool => $mail->hasTo($user->email) && $mail->messageContent['export_failed'] === true
        );
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @return array<string, mixed>
     */
    private function config(string $module): array
    {
        return match ($module) {
            'empodat' => [
                'start_route' => 'codsearch.download',
                'download_route' => 'csv.download',
                'directory' => 'exports/empodat',
                'mail' => EmpodatCsvExportReady::class,
                'job' => \App\Jobs\Empodat\EmpodatCsvExportJob::class,
                'header_count' => 63,
                'first_columns' => ['ID', 'Station ID', 'Station Name', 'Country ID', 'Country', 'Country Code'],
                'tricky_column' => 'Description',
            ],
            'empodat_suspect' => [
                'start_route' => 'empodat_suspect.search.download',
                'download_route' => 'empodat_suspect.csv.download',
                'directory' => 'exports/empodat_suspect',
                'mail' => EmpodatSuspectCsvExportReady::class,
                'job' => \App\Jobs\EmpodatSuspect\EmpodatSuspectCsvExportJob::class,
                'header_count' => 113,
                'first_columns' => ['ID', 'Norman SUS ID', 'Substance Name', 'Concentration', 'Units'],
                'tricky_column' => 'Units',
            ],
        };
    }

    /**
     * Create the public module row and a verified user.
     */
    private function openModule(string $code): User
    {
        DatabaseEntity::factory()->public()->create(['code' => $code]);

        return User::factory()->create();
    }

    private function seedModule(string $module, User $user): QueryLog
    {
        return $module === 'empodat' ? $this->seedEmpodatRows($user) : $this->seedSuspectRows($user);
    }

    /**
     * Three empodat_main rows (ids 1-3) for substances 10-12; row 1 carries the tricky text in empodat_minor.description.
     */
    private function seedEmpodatRows(User $user): QueryLog
    {
        DB::table('empodat_stations')->insert(['id' => 1, 'name' => 'Test Station']);

        foreach ([[10, '10001', 'Alpha'], [11, '10002', 'Bravo'], [12, '10003', 'Charlie']] as $index => [$substanceId, $code, $name]) {
            Substance::factory()->create(['id' => $substanceId, 'code' => $code, 'name' => $name, 'added_by' => $user->id]);
            $id = $index + 1;

            DB::table('empodat_main')->insert([
                'id' => $id,
                'station_id' => 1,
                'substance_id' => $substanceId,
                'sampling_date_year' => 2020,
                'concentration_value' => 1.5 * $id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('empodat_minor')->insert([
                'id' => $id,
                'description' => $id === 1 ? self::TRICKY_VALUE : 'plain',
            ]);
        }

        return QueryLog::create([
            'content' => json_encode(['request' => [], 'bindings' => []]),
            'query' => 'select empodat_main.id from empodat_main where empodat_main.id in (1,2,3)',
            'user_id' => $user->id,
            'database_key' => 'empodat',
            'actual_count' => 3,
        ]);
    }

    /**
     * Three empodat_suspect_main rows (ids 1-3); row 1 carries the tricky text in units.
     */
    private function seedSuspectRows(User $user): QueryLog
    {
        DB::table('empodat_stations')->insert(['id' => 1, 'name' => 'Test Station', 'short_sample_code' => 'TS-1']);

        foreach ([[10, '10001', 'Alpha'], [11, '10002', 'Bravo'], [12, '10003', 'Charlie']] as $index => [$substanceId, $code, $name]) {
            Substance::factory()->create(['id' => $substanceId, 'code' => $code, 'name' => $name, 'added_by' => $user->id]);
            $id = $index + 1;

            DB::table('empodat_suspect_main')->insert([
                'id' => $id,
                'is_numeric_concentration' => true,
                'substance_id' => $substanceId,
                'station_id' => 1,
                'concentration' => 2.5 * $id,
                'units' => $id === 1 ? self::TRICKY_VALUE : 'ng/L',
            ]);
        }

        return QueryLog::create([
            'content' => json_encode(['request' => ['substances' => [10, 11, 12]], 'bindings' => []]),
            'query' => 'select empodat_suspect_main.id from empodat_suspect_main where empodat_suspect_main.id in (1,2,3)',
            'user_id' => $user->id,
            'database_key' => 'empodat_suspect',
            'actual_count' => 3,
        ]);
    }

    /**
     * Three Lowest PNEC rows for NS00000060-62 with CAS 50-00-0, 51-00-0, 52-00-0.
     */
    private function seedEcotoxRows(User $user): void
    {
        foreach ([[60, 'Alpha', '50-00-0'], [61, 'Bravo', '51-00-0'], [62, 'Charlie', '52-00-0']] as [$susId, $name, $cas]) {
            $substance = Substance::factory()->create([
                'code' => sprintf('%08d', $susId),
                'name' => $name,
                'cas_number' => $cas,
                'added_by' => $user->id,
            ]);

            LowestPNEC::create([
                'sus_id' => $susId,
                'substance_id' => $substance->id,
                'lowest_pnec_value_1' => 1.5,
                'lowest_date_1' => '2020-01-02 00:00:00',
                'lowest_exp_pred_1' => 1,
            ]);
        }
    }

    private function makePnecExport(User $user, string $status): ExportDownload
    {
        return ExportDownload::create([
            'user_id' => $user->id,
            'filename' => LowestPnecCsvWriter::newFilename(),
            'format' => 'csv',
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'database_key' => 'ecotox.pnec',
            'record_count' => 3,
            'status' => $status,
            'started_at' => now(),
        ]);
    }

    /**
     * Parse CSV text (BOM stripped) into rows of columns; embedded newlines stay inside their field.
     *
     * @return list<list<string|null>>
     */
    private function parseCsv(string $content): array
    {
        $content = str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content;
        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $content);
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        return $rows;
    }
}

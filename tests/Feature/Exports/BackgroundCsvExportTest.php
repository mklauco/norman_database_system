<?php

declare(strict_types=1);

namespace Tests\Feature\Exports;

use App\Jobs\Ecotox\LowestPnecCsvExportJob;
use App\Jobs\Empodat\EmpodatCsvExportJob;
use App\Jobs\EmpodatSuspect\EmpodatSuspectCsvExportJob;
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

    private const SEA_REGION = 'Adriatic "Northern" Sea, Šibenik';

    /** Columns of the Surface water layout: column index => the texts of its three header rows. */
    private const SURFACE_WATER_HEADERS = [
        0 => ['', 'ID', ''],
        1 => ['COUNTRY', 'Name of country', ''],
        2 => ['SAMPLING SITE / STATION', 'Station name and codes', 'Name'],
        13 => ['ECOSYSTEM / MATRIX: WATER - SURFACE WATER', 'Sample matrix', ''],
        15 => ['DETERMINAND / MEASURAND', 'Individual compound', ''],
        16 => ['', 'NORMAN SusDat ID', ''],
        26 => ['', '', 'Hour'],
        27 => ['', '', 'Minute'],
        44 => ['', 'REMARK', ''],
        77 => ['ADDITIONAL MATRIX INFORMATION', 'Sea region name', ''],
        78 => ['', 'Ocean category', ''],
        79 => ['', 'Salinity', '[‰]'],
        80 => ['', 'Total suspended solids (TSS)', '[mg/l]'],
        81 => ['', 'Suspended particulate matter concentration', '[mg/l]'],
    ];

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

    /**
     * EMPODAT Suspect requires login, so a guest is redirected there instead.
     *
     * @return array<string, array{0: string}>
     */
    public static function modulesWithoutLoginRequirement(): array
    {
        return [
            'empodat' => ['empodat'],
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
        $headerRows = array_splice($rows, 0, $this->config($module)['header_rows']);
        $this->assertCount(3, $rows);
        foreach ([...$headerRows, ...$rows] as $row) {
            $this->assertCount($this->config($module)['header_count'], $row);
        }
        $this->assertSame(['1', '2', '3'], array_map(fn (array $row): string => $row[0], $rows));

        if ($module === 'empodat_suspect') {
            $this->assertSame($this->config($module)['first_columns'], array_slice($headerRows[0], 0, count($this->config($module)['first_columns'])));
            $this->assertSame(['NS10001', 'Alpha'], array_slice($rows[0], 1, 2));
            $this->assertSame(['NS10002', 'Bravo'], array_slice($rows[1], 1, 2));
            $this->assertSame(['NS10003', 'Charlie'], array_slice($rows[2], 1, 2));
        } else {
            foreach (self::SURFACE_WATER_HEADERS as $index => $texts) {
                $this->assertSame($texts, array_column($headerRows, $index), "header of column {$index}");
            }
            $this->assertSame(['Alpha', 'NS10001'], array_slice($rows[0], 15, 2));
            $this->assertSame(['Bravo', 'NS10002'], array_slice($rows[1], 15, 2));
            $this->assertSame(['Charlie', 'NS10003'], array_slice($rows[2], 15, 2));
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
        $headerRows = array_splice($rows, 0, $this->config($module)['header_rows']);
        $names = $headerRows[$this->config($module)['names_row']];

        $column = array_search($this->config($module)['tricky_column'], $names, true);
        $this->assertIsInt($column);
        $this->assertSame(self::TRICKY_VALUE, $rows[0][$column]);
        $this->assertCount(count($names), $rows[0]);

        if ($module === 'empodat') {
            // Record 1: every filled column, all others empty.
            $this->assertSame(array_replace(array_fill(0, 82, ''), [
                0 => '1',
                2 => 'Test Station',
                13 => 'Water - Surface water - River water',
                15 => 'Alpha',
                16 => 'NS10001',
                17 => 'CAS_RN: 50-00-0',
                18 => 'AAAAAAAAAAAAAA-BBBBBBBBBB-N',
                21 => '1.5',
                22 => 'µg/l',
                23 => '12',
                24 => '06',
                25 => '2020',
                26 => '13',
                27 => '5',
                44 => self::TRICKY_VALUE,
                77 => self::SEA_REGION,
                78 => 'Coastal / transitional waters',
                79 => '4.5',
                80 => '12.5',
                81 => '3.25',
            ]), $rows[0]);

            // Record 2: no stored time, so hour and minute are empty, and no matrix values.
            $this->assertSame(['00', '00', '2020', '', ''], array_slice($rows[1], 23, 5));
            $this->assertSame('plain', $rows[1][44]);
            $this->assertSame(['', '', '', '', ''], array_slice($rows[1], 77, 5));
        }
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

    #[DataProvider('modulesWithoutLoginRequirement')]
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

        // A directory where the file should be written makes writing it fail without any database error.
        Storage::disk('local')->makeDirectory($this->config($module)['directory'].'/'.$filename);

        $jobClass = $this->config($module)['job'];
        (new $jobClass($queryLog->id, $user, $filename))->handle();

        $export = ExportDownload::where('filename', $filename)->firstOrFail();
        $this->assertSame('failed', $export->status);
        $this->assertNotEmpty($export->message);
        $this->assertSame([], Storage::disk('local')->files($this->config($module)['directory']), 'no partial file may remain');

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
                'job' => EmpodatCsvExportJob::class,
                'header_rows' => 3,
                'names_row' => 1,
                'header_count' => 82,
                'tricky_column' => 'REMARK',
            ],
            'empodat_suspect' => [
                'start_route' => 'empodat_suspect.search.download',
                'download_route' => 'empodat_suspect.csv.download',
                'directory' => 'exports/empodat_suspect',
                'mail' => EmpodatSuspectCsvExportReady::class,
                'job' => EmpodatSuspectCsvExportJob::class,
                'header_rows' => 1,
                'names_row' => 0,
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
     * Three Surface water empodat_main rows (ids 1-3) for substances 10-12. Row 1 carries the tricky text in
     * empodat_minor.remark, a stored sampling time and the sea region, ocean category, salinity, TSS and SPM values.
     * Rows 2 and 3 have no stored time and no matrix row.
     */
    private function seedEmpodatRows(User $user): QueryLog
    {
        DB::table('empodat_stations')->insert(['id' => 1, 'name' => 'Test Station']);
        DB::table('list_matrices')->insert(['id' => 1, 'name' => 'Water - Surface water - River water', 'dct_name' => 'Surface water', 'unit' => 'µg/l']);
        DB::table('list_sea_regions')->insert(['id' => 1, 'name' => self::SEA_REGION]);
        DB::table('list_ocean_categories')->insert(['id' => 1, 'name' => 'Coastal / transitional waters']);

        foreach ([[10, '10001', 'Alpha'], [11, '10002', 'Bravo'], [12, '10003', 'Charlie']] as $index => [$substanceId, $code, $name]) {
            Substance::factory()->create([
                'id' => $substanceId,
                'code' => $code,
                'name' => $name,
                'cas_number' => '50-00-'.$index,
                'stdinchikey' => 'AAAAAAAAAAAAAA-BBBBBBBBBB-N',
                'added_by' => $user->id,
            ]);
            $id = $index + 1;

            DB::table('empodat_main')->insert([
                'id' => $id,
                'station_id' => 1,
                'matrix_id' => 1,
                'substance_id' => $substanceId,
                'sampling_date_year' => 2020,
                'concentration_value' => 1.5 * $id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('empodat_minor')->insert([
                'id' => $id,
                'remark' => $id === 1 ? self::TRICKY_VALUE : 'plain',
                'sampling_date_d' => $id === 1 ? '12' : null,
                'sampling_date_m' => $id === 1 ? '06' : null,
                'sampling_date_t' => $id === 1 ? '13:05:00' : null,
            ]);
        }

        DB::table('empodat_matrix_water_surface')->insert([
            'id' => 1,
            'sea_region_id' => 1,
            'ocean_category_id' => 1,
            'salinity' => 4.50,
            'tss' => '12.5',
            'spm_conc' => '3.25',
        ]);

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

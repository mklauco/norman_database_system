<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Mail\Empodat\CsvExportReady;
use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The EMPODAT user path: module home, search form, search by country with a result row (record id for the
 * detail modal, whose data comes from the JSON endpoint), CSV download for a logged-in user and refusal for a guest.
 *
 * Sample data: one country (id 1), one matrix, one substance, one unprotected file, one station and one
 * empodat_main row (id 1).
 */
class EmpodatUserPathTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private int $recordId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        Mail::fake();

        DatabaseEntity::factory()->public()->create(['code' => 'empodat']);
        $this->user = User::factory()->create();
        $this->recordId = $this->seedRecord();
    }

    public function test_module_home_opens(): void
    {
        $response = $this->get(route('codhome.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }

    public function test_search_form_opens(): void
    {
        $response = $this->get(route('codsearch.filter'));

        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
        $response->assertSee(route('codsearch.search'), false);
    }

    public function test_search_by_country_shows_the_record_and_its_detail_data_opens(): void
    {
        $results = $this->get($this->searchUrl());

        $results->assertOk();
        $results->assertSessionMissing('error');
        $results->assertSessionMissing('failure');
        $detailUrl = route('codsearch.show', $this->recordId);
        $results->assertSee('href="'.$detailUrl.'"', false);

        $this->getJson($detailUrl)->assertOk()->assertJsonPath('id', $this->recordId);
    }

    public function test_logged_in_user_follows_the_csv_link_and_gets_a_csv_file(): void
    {
        $results = $this->actingAs($this->user)->get($this->searchUrl());
        $results->assertOk();
        $results->assertSessionMissing('error');

        $startUrl = route('codsearch.download', ['query_log_id' => (int) QueryLog::query()->orderByDesc('id')->value('id')]);
        $results->assertSee('href="'.$startUrl.'"', false);

        $this->actingAs($this->user)->get($startUrl)->assertRedirect()->assertSessionHas('success');

        $export = ExportDownload::query()->firstOrFail();
        $this->assertSame('completed', $export->status);
        Storage::disk('local')->assertExists('exports/empodat/'.$export->filename);
        Mail::assertQueued(CsvExportReady::class);

        $file = $this->actingAs($this->user)->get(route('csv.download', ['filename' => $export->filename]));

        $file->assertOk();
        $file->assertDownload($export->filename);
        $this->assertStringContainsString('text/csv', (string) $file->headers->get('Content-Type'));
    }

    public function test_guest_cannot_start_the_csv_download(): void
    {
        $this->get($this->searchUrl())->assertOk();
        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');

        $this->get(route('codsearch.download', ['query_log_id' => $queryLogId]))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, ExportDownload::count());
        Mail::assertNothingQueued();
    }

    private function searchUrl(): string
    {
        return route('codsearch.search', ['displayOption' => 0, 'countrySearch' => [1]]);
    }

    /**
     * Minimum FK chain for one searchable record; returns the empodat_main id.
     */
    private function seedRecord(): int
    {
        DB::table('list_countries')->insert(['id' => 1, 'code' => 'NL', 'name' => 'Netherlands']);
        DB::table('empodat_search_countries')->insert(['id' => 1, 'country_id' => 1]);
        $matrixId = DB::table('list_matrices')->insertGetId(['name' => 'Soil - Bulk', 'unit' => 'µg/kg dw']);
        $substanceId = DB::table('susdat_substances')->insertGetId(['code' => '00012345', 'name' => 'Test substance']);
        $indicatorId = DB::table('list_concentration_indicators')->insertGetId(['name' => 'Less than LoD']);
        $fileId = DB::table('files')->insertGetId([
            'name' => 'Test file',
            'original_name' => 'test.xlsx',
            'is_protected' => false,
            'is_deleted' => false,
        ]);
        $stationId = DB::table('empodat_stations')->insertGetId([
            'name' => 'Test station',
            'country' => 'NL',
            'country_id' => 1,
            'latitude' => 52.0,
            'longitude' => 5.0,
        ]);
        $mainId = DB::table('empodat_main')->insertGetId([
            'station_id' => $stationId,
            'substance_id' => $substanceId,
            'matrix_id' => $matrixId,
            'file_id' => $fileId,
            'country_id' => 1,
            'sampling_date_year' => 2024,
            'concentration_value' => 0.0,
            'concentration_indicator_id' => $indicatorId,
        ]);
        DB::table('empodat_minor')->insert(['id' => $mainId, 'sampling_date' => '2024-11-13 00:00:00']);

        return $mainId;
    }
}

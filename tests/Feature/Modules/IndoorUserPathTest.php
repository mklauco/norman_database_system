<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The path a user walks in the Indoor module: home, search form, search, record detail, CSV download.
 *
 * Sample data: one indoor record (id 101), Germany, matrix "Dust".
 */
class IndoorUserPathTest extends TestCase
{
    use RefreshDatabase;

    private const RECORD_ID = 101;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'indoor']);
        $this->seedSampleData();
    }

    public function test_user_walks_the_whole_path_from_home_to_the_csv_file(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('indoorhome.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('indoor.search.filter')));

        $results = $this->actingAs($user)->get($this->searchUrl());
        $this->assertPageOk($results);
        $detailLink = route('indoor.show', self::RECORD_ID);
        $results->assertSee('href="'.$detailLink.'"', false);

        $this->assertPageOk($this->actingAs($user)->get($detailLink));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $downloadLink = route('indoor.search.download', ['query_log_id' => $queryLogId]);
        $results->assertSee('href="'.$downloadLink.'"', false);

        $start = $this->actingAs($user)->get($downloadLink);
        $start->assertRedirect();
        $start->assertSessionMissing('error');
        $start->assertSessionMissing('failure');

        $export = ExportDownload::query()->firstOrFail();
        $this->assertSame('completed', $export->status);

        $csv = $this->actingAs($user)->get(route('indoor.csv.download', ['filename' => $export->filename]));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->get($this->searchUrl())->assertOk();
        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');

        $response = $this->get(route('indoor.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::count());
    }

    private function searchUrl(): string
    {
        return route('indoor.search.search', [
            'countrySearch' => ['DE'],
            'matrixSearch' => [1],
        ]);
    }

    private function assertPageOk(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }

    private function seedSampleData(): void
    {
        foreach (['dpc', 'matrix', 'dic', 'dtoe', 'dcoe'] as $lookup) {
            DB::table('indoor_data_'.$lookup)->insert(['id' => 1, 'name' => $lookup === 'matrix' ? 'Dust' : 'Sample '.$lookup]);
        }
        DB::table('indoor_data_country')->insert(['id' => 1, 'abbreviation' => 'DE', 'name' => 'Germany']);
        DB::table('indoor_main')->insert([
            'id' => self::RECORD_ID,
            'sus_id' => 0,
            'country' => 'DE',
            'country_other' => '',
            'station_name' => 'Station One',
            'national_name' => '',
            'short_sample_code' => '',
            'sample_code' => 'S-1',
            'provider_code' => '',
            'code_ec' => '',
            'code_other' => '',
            'east_west' => '',
            'longitude_d' => '',
            'longitude_m' => '',
            'longitude_s' => '',
            'longitude_decimal' => '',
            'north_south' => '',
            'latitude_d' => '',
            'latitude_m' => '',
            'latitude_s' => '',
            'latitude_decimal' => '',
            'dpc_id' => 1,
            'altitude' => '',
            'matrix_id' => 1,
            'matrix_other' => '',
            'dcot_id' => 0,
            'dic_id' => 1,
            'concentration_value' => 1.5,
            'concentration_unit' => 'ng/g',
            'estimated_age' => 0,
            'sampling_date_y' => 2020,
            'sampling_date_m' => 1,
            'sampling_date_d' => 1,
            'sampling_date_t' => '00:00:00',
            'sampling_duration' => '',
            'dtoe_id' => 1,
            'dcoe_id' => 1,
            'dcoe_other' => '',
            'id_method' => 0,
            'id_data' => 0,
            'remark' => '',
        ]);
    }
}

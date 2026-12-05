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
 * The path a user walks in the ARBG Bacteria part: home, search form, search, record detail, CSV download.
 *
 * Sample data: one bacteria record (id 101), Germany, organisation "Org A".
 */
class ArbgBacteriaUserPathTest extends TestCase
{
    use RefreshDatabase;

    private const RECORD_ID = 101;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'arbg']);
        $this->seedSampleData();
    }

    public function test_user_walks_the_whole_path_from_home_to_the_csv_file(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('arbghome.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('arbg.bacteria.search.filter')));

        $results = $this->actingAs($user)->get($this->searchUrl());
        $this->assertPageOk($results);
        $detailLink = route('arbg.bacteria.show', self::RECORD_ID);
        $results->assertSee('href="'.$detailLink.'"', false);

        $this->assertPageOk($this->actingAs($user)->get($detailLink));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $downloadLink = route('arbg.bacteria.search.download', ['query_log_id' => $queryLogId]);
        $results->assertSee('href="'.$downloadLink.'"', false);

        $start = $this->actingAs($user)->get($downloadLink);
        $start->assertRedirect();
        $start->assertSessionMissing('error');
        $start->assertSessionMissing('failure');

        $export = ExportDownload::query()->firstOrFail();
        $this->assertSame('completed', $export->status);

        $csv = $this->actingAs($user)->get(route('arbg.bacteria.csv.download', ['filename' => $export->filename]));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->get($this->searchUrl())->assertOk();
        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');

        $response = $this->get(route('arbg.bacteria.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::count());
    }

    private function searchUrl(): string
    {
        return route('arbg.bacteria.search.search', [
            'countrySearch' => ['DE'],
            'organisationSearch' => ['Org A'],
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
        DB::table('arbg_data_sample_matrix')->insert(['id' => 1, 'name' => 'Surface water']);
        DB::table('arbg_data_bacterial_group')->insert(['id' => 1, 'name' => 'Escherichia']);
        DB::table('arbg_data_country')->insert(['id' => 1, 'abbreviation' => 'DE', 'name' => 'Germany']);
        DB::table('arbg_bacteria_coordinates')->insert(['id' => 1, 'country_id' => 'DE', 'station_name' => 'Station One']);
        DB::table('arbg_bacteria_data_source')->insert(['id' => 1, 'organisation' => 'Org A']);
        DB::table('arbg_bacteria_main')->insert([
            'id' => self::RECORD_ID,
            'sample_matrix_id' => 1,
            'bacterial_group_id' => 1,
            'method_id' => 1,
            'source_id' => 1,
            'coordinate_id' => 1,
            'sampling_date_year' => 2020,
        ]);
    }
}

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
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The path a user walks in the Passive sampling module: home, search form, search, record detail, CSV download.
 *
 * Sample data: one passive sampling record (id 101), Germany, matrix "Water".
 */
class PassiveUserPathTest extends TestCase
{
    use RefreshDatabase;

    private const RECORD_ID = 101;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'passive']);
        $this->seedSampleData();
    }

    public function test_user_walks_the_whole_path_from_home_to_the_csv_file(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('passivehome.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('passive.search.filter')));

        $results = $this->actingAs($user)->get($this->searchUrl());
        $this->assertPageOk($results);
        $detailLink = route('passive.search.show', self::RECORD_ID);
        $results->assertSee('href="'.$detailLink.'"', false);

        $this->assertPageOk($this->actingAs($user)->get($detailLink));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $downloadLink = route('passive.search.download', ['query_log_id' => $queryLogId]);
        $results->assertSee('href="'.$downloadLink.'"', false);

        $start = $this->actingAs($user)->get($downloadLink);
        $start->assertRedirect();
        $start->assertSessionMissing('error');
        $start->assertSessionMissing('failure');

        $export = ExportDownload::query()->firstOrFail();
        $this->assertSame('completed', $export->status);

        $csv = $this->actingAs($user)->get(route('passive.csv.download', ['filename' => $export->filename]));
        $csv->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->get($this->searchUrl())->assertOk();
        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');

        $response = $this->get(route('passive.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::count());
    }

    public function test_guest_cannot_edit_or_update_but_user_with_the_passive_role_can_open_edit(): void
    {
        $this->get(route('passive.search.edit', ['search' => self::RECORD_ID]))
            ->assertRedirect(route('login'));
        $this->put(route('passive.search.update', ['search' => self::RECORD_ID]), ['unit' => 'changed'])
            ->assertRedirect(route('login'));
        $this->assertSame('ng/L', DB::table('passive_sampling_main')->where('id', self::RECORD_ID)->value('unit'));

        Role::firstOrCreate(['name' => 'passive', 'guard_name' => 'web']);
        $editor = User::factory()->create();
        $editor->assignRole('passive');

        $this->assertPageOk($this->actingAs($editor)->get(route('passive.search.edit', ['search' => self::RECORD_ID])));
    }

    private function searchUrl(): string
    {
        return route('passive.search.search', [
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
        DB::table('passive_data_country')->insert(['id' => 1, 'abbreviation' => 'DE', 'name' => 'Germany']);
        DB::table('passive_data_matrix')->insert(['id' => 1, 'name' => 'Water']);
        DB::table('passive_sampling_main')->insert([
            'id' => self::RECORD_ID,
            'sus_id' => 0,
            'country_id' => 'DE',
            'ds_stretch_start_and_end' => '',
            'matrix_id' => 1,
            'matrix_other' => '',
            'type_sampling_id' => 0,
            'type_sampling_other' => '',
            'passive_sampler_other' => '',
            'sampler_mass' => '',
            'sampler_surface_area' => '',
            'date_sampling_start_year' => 2020,
            'exposure_time_days' => '',
            'exposure_time_hours' => '',
            'dic_id' => 0,
            'concentration_value' => 1.5,
            'unit' => 'ng/L',
            'am_id' => 0,
            'org_id' => 0,
            'orig_compound' => '',
            'orig_cas_no' => '',
            'p_determinand_id' => '',
            'p_a_exposure_time' => '',
            'p_a_cruise_dates' => '',
            'p_a_river_km' => '',
            'p_a_sampler_sheets_disks_nr' => '',
            'p_a_sample_code' => '',
        ]);
    }
}

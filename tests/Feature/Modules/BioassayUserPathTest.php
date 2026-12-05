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
 * The path of a user through the Bioassay module: home, search form, search, record detail, CSV download.
 *
 * Sample data: one field study (id 1) from Germany, bioassay Alpha assay, endpoint Beta endpoint, main
 * determinand Gamma determinand, performed in 2020.
 */
class BioassayUserPathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        $this->seedSampleData();
    }

    public function test_user_goes_from_home_through_search_and_detail_to_the_csv_download(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('bioassayhome.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('bioassay.search.filter')));

        $results = $this->actingAs($user)->get($this->searchUrl());
        $this->assertPageOk($results);

        $detailUrl = route('bioassay.search.show', 1);
        $results->assertSee('href="'.$detailUrl.'"', false);
        $this->assertPageOk($this->actingAs($user)->get($detailUrl));

        $downloadUrl = $this->downloadUrlOn($results);
        $start = $this->actingAs($user)->get($downloadUrl);
        $start->assertRedirect();
        $start->assertSessionMissing('error');

        $csv = $this->actingAs($user)->get((string) $start->headers->get('Location'));
        $csv->assertOk();
        $csv->assertDownload();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertSame(1, ExportDownload::query()->where('status', 'completed')->count());
    }

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->assertPageOk($this->get($this->searchUrl()));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $response = $this->get(route('bioassay.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::query()->count());
    }

    private function searchUrl(): string
    {
        return route('bioassay.search.search', ['displayOption' => 0, 'countrySearch' => [1]]);
    }

    private function assertPageOk(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }

    private function downloadUrlOn(TestResponse $results): string
    {
        $this->assertSame(1, preg_match('#href="([^"]*/search/downloadjob/\d+)"#', $results->getContent(), $matches));

        return $matches[1];
    }

    private function seedSampleData(): void
    {
        DatabaseEntity::factory()->public()->create(['code' => 'bioassay', 'number_of_records' => 1]);

        DB::table('monitor_x_country')->insert(['id' => 1, 'name' => 'Germany']);
        DB::table('monitor_x_bioassay_name')->insert(['id' => 1, 'name' => 'Alpha assay']);
        DB::table('monitor_x_endpoint')->insert(['id' => 1, 'name' => 'Beta endpoint']);
        DB::table('monitor_x_main_determinand')->insert(['id' => 1, 'name' => 'Gamma determinand']);

        DB::table('bioassay_monitor_data_source')->insert(array_merge(
            array_fill_keys([
                'm_ds_organisation', 'm_ds_address', 'm_ds_country', 'm_ds_laboratory', 'm_ds_author',
                'm_ds_email', 'm_ds_monitoring_other', 'm_ds_project',
            ], ''),
            ['id' => 1, 'm_ds_organisation' => 'Sample Organisation', 'm_data_source_id' => 0, 'm_monitoring_id' => 0],
        ));

        DB::table('bioassay_monitor_sample_data')->insert(array_merge(
            array_fill_keys([
                'auxiliary_sample_identification', 'country_other', 'station_name', 'station_national_code',
                'station_ec_code_wise', 'station_ec_code_other', 'other_station_code', 'longitude', 'latitude',
                'altitude', 'sample_matrix_other', 'sampling_technique_other', 'fraction_other', 'name',
                'river_basin_name', 'river_km', 'proxy_pressures_other', 'sampling_depth', 'surface_area',
                'salinity_mean', 'spm_concentration', 'ph', 'temperature', 'dissolved_organic_carbon',
                'conductivity', 'guideline', 'reference',
            ], ''),
            array_fill_keys([
                'sampling_start_day', 'sampling_start_month', 'sampling_start_year', 'sampling_start_hour',
                'sampling_start_minute', 'sampling_duration_days', 'sampling_duration_hours',
            ], 0),
            ['id' => 1, 'm_ds_id' => 1, 'm_country_id' => 1, 'station_name' => 'Sample Station'],
        ));

        DB::table('bioassay_field_studies')->insert(array_merge(
            array_fill_keys([
                'm_auxiliary_sample_identification', 'm_bioassay_type_other', 'bioassay_name_other',
                'adverse_outcome_other', 'test_organism_other', 'cell_line_strain_other', 'endpoint_other',
                'effect_other', 'measured_parameter_other', 'exposure_duration', 'effect_significantly',
                'maximal_tested_ref', 'dose_response_relationship', 'main_determinand_other', 'value_determinand',
                'effect_equivalent_other', 'value_effect_equivalent', 'standard_substance_other',
                'limit_of_detection', 'limit_of_quantification', 'date_performed_month', 'date_performed_year',
                'bioassay_performed', 'guideline', 'deviation', 'describe_deviation', 'assay_format_other',
                'solvent_other', 'max_solvent_concentration', 'test_medium', 'test_system_other', 'no_organisms',
                'age_organisms', 'life_stage_other', 'no_experiment_repetitions', 'no_replicates_per_treatment',
                'no_concentration_treatments', 'effect_level_other', 'cv_main_determinand', 'average_cv_resopnse',
                'statistical_assessment', 'significance_level', 'statistical_calculation', 'positive_control_tested',
                'positive_control_other', 'compliance_guideline_values', 'compliance_long_term',
                'solvent_control_tested', 'respective_blank_sample', 'temperature_test', 'temperature_compliance',
                'ph_sample_test', 'ph_sample_adjusted', 'ph_compliance', 'do_sample_test', 'do_compliance',
                'conductivity_sample_test', 'conductivity_compliance', 'ammonium_measured', 'ammonium_compliance',
                'light_intensity', 'photoperiod', 'reference_method', 'reference_paper',
            ], ''),
            [
                'id' => 1,
                'm_sd_id' => 1,
                'm_ds_id' => 1,
                'm_bioassay_name_id' => 1,
                'm_endpoint_id' => 1,
                'm_main_determinand_id' => 1,
                'date_performed_year' => '2020',
            ],
        ));
    }
}

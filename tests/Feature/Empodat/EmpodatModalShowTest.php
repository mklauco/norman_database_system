<?php

declare(strict_types=1);

namespace Tests\Feature\Empodat;

use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Modal-data endpoint behind the EMPODAT search-page "open record" modal
 * (`codsearch.show`): sampling-date formatting, main sections and file
 * visibility (protected files are hidden from guests, visible to admins).
 */
class EmpodatModalShowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        DatabaseEntity::factory()->public()->create(['code' => 'empodat']);
    }

    public function test_modal_endpoint_returns_year_when_minor_sampling_date_is_legacy_zero_sentinel(): void
    {
        $id = $this->seedRecord(minorSamplingDate: '0000-00-00 00:00:00', samplingDateYear: 2024);

        $response = $this->getJson(route('codsearch.show', $id));

        $response->assertOk();
        $response->assertJsonPath('formatted_sampling_date', '2024');

        // The broken Carbon serialisation of the zero-datetime
        // ('-000001-11-30T00:00:00.000000Z' / '-0001-11-30...') must never
        // leak into the modal payload as the formatted date.
        $this->assertNotEquals('-0001-11-30', $response->json('formatted_sampling_date'));
        $this->assertStringNotContainsString(
            '-000001-11-30',
            (string) $response->json('formatted_sampling_date'),
        );
    }

    public function test_modal_endpoint_returns_legacy_date_when_minor_has_real_date(): void
    {
        $id = $this->seedRecord(minorSamplingDate: '2024-11-13 00:00:00', samplingDateYear: 2024);

        $response = $this->getJson(route('codsearch.show', $id));

        $response->assertOk();
        $response->assertJsonPath('formatted_sampling_date', '13.11.2024');
        $response->assertJsonPath('sampling_date_display', '13.11.2024');
    }

    public function test_modal_endpoint_returns_na_when_no_date_data_available(): void
    {
        $id = $this->seedRecord(minorSamplingDate: null, samplingDateYear: null);

        $response = $this->getJson(route('codsearch.show', $id));

        $response->assertOk();
        $response->assertJsonPath('formatted_sampling_date', 'N/A');
    }

    public function test_modal_endpoint_returns_main_sections_filled(): void
    {
        $id = $this->seedRecord();

        $response = $this->getJson(route('codsearch.show', $id));

        $response->assertOk();
        $response->assertJsonPath('id', $id);

        foreach (['substance', 'station', 'matrix', 'station_details'] as $section) {
            $this->assertNotEmpty($response->json($section), "Section {$section} is empty.");
        }

        $response->assertJsonPath('substance.name', 'Test substance');
        $response->assertJsonPath('station.name', 'Test station');
        $response->assertJsonPath('matrix.name', 'Soil - Bulk');
    }

    public function test_record_of_protected_file_is_hidden_from_guest(): void
    {
        $id = $this->seedRecord(isProtected: true);

        $this->getJson(route('codsearch.show', $id))->assertNotFound();
    }

    public function test_record_of_deleted_file_is_hidden_from_guest(): void
    {
        $id = $this->seedRecord(isDeleted: true);

        $this->getJson(route('codsearch.show', $id))->assertNotFound();
    }

    public function test_record_of_protected_file_is_returned_to_admin(): void
    {
        $id = $this->seedRecord(isProtected: true);
        $admin = User::factory()->create();
        $admin->assignRole(Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $this->actingAs($admin)
            ->getJson(route('codsearch.show', $id))
            ->assertOk()
            ->assertJsonPath('id', $id);
    }

    /**
     * Build the minimum FK chain (countries, matrices, substances, files,
     * stations, main, minor) required for `EmpodatController::show()` to
     * resolve and return JSON.
     *
     * Returns the id of the seeded `empodat_main` row.
     */
    private function seedRecord(
        ?string $minorSamplingDate = '0000-00-00 00:00:00',
        ?int $samplingDateYear = 2024,
        bool $isProtected = false,
        bool $isDeleted = false,
    ): int {
        $countryId = DB::table('list_countries')->insertGetId([
            'code' => 'NL',
            'name' => 'Netherlands',
        ]);

        $matrixId = DB::table('list_matrices')->insertGetId([
            'name' => 'Soil - Bulk',
            'unit' => 'µg/kg dw',
        ]);

        $substanceId = DB::table('susdat_substances')->insertGetId([
            'code' => '00012345',
            'name' => 'Test substance',
        ]);

        // Indicator id=2 is the "Less than LoD" semantic in this app.
        // Seed it so the FK on empodat_main.concentration_indicator_id resolves.
        $concentrationIndicatorId = DB::table('list_concentration_indicators')->insertGetId([
            'name' => 'Less than LoD',
        ]);

        // is_deleted / is_protected default to false → visible to the
        // anonymous-user filter in `EmpodatMain::scopeByUserPermissions`.
        $fileId = DB::table('files')->insertGetId([
            'name' => 'Test file',
            'original_name' => 'test.xlsx',
            'is_protected' => $isProtected,
            'is_deleted' => $isDeleted,
        ]);

        $stationId = DB::table('empodat_stations')->insertGetId([
            'name' => 'Test station',
            'country' => 'NL',
            'country_id' => $countryId,
            'latitude' => 52.0,
            'longitude' => 5.0,
        ]);

        $mainId = DB::table('empodat_main')->insertGetId([
            'station_id' => $stationId,
            'substance_id' => $substanceId,
            'matrix_id' => $matrixId,
            'file_id' => $fileId,
            'country_id' => $countryId,
            'sampling_date_year' => $samplingDateYear,
            'concentration_value' => 0.0,
            // Less-than-LoD indicator — the modal renders this without
            // touching `concentration_value`.
            'concentration_indicator_id' => $concentrationIndicatorId,
        ]);

        DB::table('empodat_minor')->insert([
            'id' => $mainId,
            'sampling_date' => $minorSamplingDate,
        ]);

        return $mainId;
    }
}

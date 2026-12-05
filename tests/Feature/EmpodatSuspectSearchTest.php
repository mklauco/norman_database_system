<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Proof that a user with the role empodat_suspect can use the EMPODAT Suspect search on the web:
 * the form, every applied filter, combined filters, the result table and the CSV download.
 *
 * Sample data (empodat_suspect_main ids 101-120):
 *
 * - stations: 1 = Germany / Water / 2018, 2 = France / Sediments / 2022,
 *   3 = Germany / Sediments / 2020, 4 = France / Water / 2020
 * - substances: 501 Alpha (category 1, source 1), 502 Bravo (category 1, source 2),
 *   503 Charlie (category 2, source 1), 504 Delta (category 2, source 2), 505 Echo (no category, no source)
 * - files: 1 = File A, 2 = File B
 *
 * Row id = 101 + 4 * (substance - 501) + (station - 1), so every substance has one row per station.
 */
class EmpodatSuspectSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        Mail::fake();

        $this->user = $this->seedSampleData();
    }

    // ---------------------------------------------------------------- user path: home and detail

    public function test_module_home_opens_for_the_role_user(): void
    {
        $response = $this->actingAs($this->user)->get(route('empodat_suspect.home.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
    }

    public function test_detail_page_opens_from_the_link_on_the_results_page(): void
    {
        $results = $this->actingAs($this->user)->get($this->searchUrl(['substances' => [502], 'countrySearch' => [1], 'matrixSearch' => [1]]));
        $results->assertOk();
        $results->assertSessionMissing('error');

        $detailUrl = route('empodat_suspect.search.show', 105);
        $results->assertSee('href="'.$detailUrl.'"', false);

        $detail = $this->actingAs($this->user)->get($detailUrl);

        $detail->assertOk();
        $detail->assertSessionMissing('error');
    }

    // ---------------------------------------------------------------- form

    public function test_form_opens_and_lists_the_sample_options(): void
    {
        $response = $this->actingAs($this->user)->get(route('empodat_suspect.search.filter'));

        $response->assertOk();
        $response->assertSee('Germany');
        $response->assertSee('France');
        $response->assertDontSee('Narnia');
        $response->assertSee('Water');
        $response->assertSee('Sediments');
        $response->assertDontSee('Moonrock');
        $response->assertSee('File A');
        $response->assertSee('File B');
        $response->assertSee('SRC1 - SourceOne');
        $response->assertSee('SRC2 - SourceTwo');
        $response->assertSee('Pesticides&nbsp;(PEST)', false);
        $response->assertSee('Pharmaceuticals&nbsp;(PHAR)', false);
        $response->assertSee('0.75 AND', false);
        $response->assertSee('0.60 AND', false);
        $response->assertSee('0.50 AND', false);
        $response->assertSee('0.20 AND', false);
        $response->assertSee(route('empodat_suspect.search.search'), false);
    }

    // ---------------------------------------------------------------- search without filters

    public function test_search_without_filters_shows_all_sample_rows(): void
    {
        $response = $this->actingAs($this->user)->get($this->searchUrl([]));

        $this->assertSearchShows($response, self::allIds());
    }

    // ---------------------------------------------------------------- one test per applied filter

    /**
     * @param  array<string, mixed>  $filter
     * @param  list<int>  $expectedIds
     */
    #[DataProvider('singleFilterProvider')]
    public function test_each_filter_returns_exactly_the_matching_rows(array $filter, array $expectedIds): void
    {
        $response = $this->actingAs($this->user)->get($this->searchUrl($filter));

        $this->assertSearchShows($response, $expectedIds);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<int>}>
     */
    public static function singleFilterProvider(): array
    {
        return [
            'substance Bravo' => [['substances' => [502]], [105, 106, 107, 108]],
            'substances Alpha and Echo' => [['substances' => [501, 505]], [101, 102, 103, 104, 117, 118, 119, 120]],
            'country Germany' => [['countrySearch' => [1]], [101, 103, 105, 107, 109, 111, 113, 115, 117, 119]],
            'country France' => [['countrySearch' => [2]], [102, 104, 106, 108, 110, 112, 114, 116, 118, 120]],
            'matrix Water' => [['matrixSearch' => [1]], [101, 104, 105, 108, 109, 112, 113, 116, 117, 120]],
            'matrix Sediments' => [['matrixSearch' => [2]], [102, 103, 106, 107, 110, 111, 114, 115, 118, 119]],
            'year from 2020 (2020 included, 2018 excluded)' => [['year_from' => '2020'], [102, 103, 104, 106, 107, 108, 110, 111, 112, 114, 115, 116, 118, 119, 120]],
            'year from 2021' => [['year_from' => '2021'], [102, 106, 110, 114, 118]],
            'year to 2020 (2020 included, 2022 excluded)' => [['year_to' => '2020'], [101, 103, 104, 105, 107, 108, 109, 111, 112, 113, 115, 116, 117, 119, 120]],
            'year to 2019' => [['year_to' => '2019'], [101, 105, 109, 113, 117]],
            'file A' => [['fileSearch' => [1]], [101, 102, 105, 107, 110, 112, 113, 115, 117, 119]],
            'file B' => [['fileSearch' => [2]], [103, 104, 106, 108, 109, 111, 114, 116, 118, 120]],
            'category Pesticides' => [['categoriesSearch' => [1]], [101, 102, 103, 104, 105, 106, 107, 108]],
            'category Pharmaceuticals' => [['categoriesSearch' => [2]], [109, 110, 111, 112, 113, 114, 115, 116]],
            'source one' => [['sourceSearch' => [1]], [101, 102, 103, 104, 109, 110, 111, 112]],
            'source two' => [['sourceSearch' => [2]], [105, 106, 107, 108, 113, 114, 115, 116]],
            'confidence level 1 (> 0.75, <= 1.00)' => [['confidenceLevelSearch' => [1]], [101, 106, 109, 113, 117]],
            'confidence level 2 (> 0.60, <= 0.75)' => [['confidenceLevelSearch' => [2]], [102, 105, 112]],
            'confidence level 3 (> 0.50, <= 0.60)' => [['confidenceLevelSearch' => [3]], [103, 108, 114, 118]],
            'confidence level 4 (> 0.20, <= 0.50)' => [['confidenceLevelSearch' => [4]], [104, 111, 115, 119]],
            'confidence level 5 (<= 0.20)' => [['confidenceLevelSearch' => [5]], [107, 110, 116, 120]],
            'confidence levels 2 and 3' => [['confidenceLevelSearch' => [2, 3]], [102, 103, 105, 108, 112, 114, 118]],
        ];
    }

    // ---------------------------------------------------------------- combined filters

    /**
     * @param  array<string, mixed>  $filter
     * @param  list<int>  $expectedIds
     */
    #[DataProvider('combinedFilterProvider')]
    public function test_combined_filters_return_only_rows_matching_all_of_them(array $filter, array $expectedIds): void
    {
        $response = $this->actingAs($this->user)->get($this->searchUrl($filter));

        $this->assertSearchShows($response, $expectedIds);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: list<int>}>
     */
    public static function combinedFilterProvider(): array
    {
        return [
            'country Germany and substance Alpha' => [
                ['countrySearch' => [1], 'substances' => [501]],
                [101, 103],
            ],
            'category Pesticides and confidence level 1' => [
                ['categoriesSearch' => [1], 'confidenceLevelSearch' => [1]],
                [101, 106],
            ],
            'year from 2020, matrix Water and source two' => [
                ['year_from' => '2020', 'matrixSearch' => [1], 'sourceSearch' => [2]],
                [108, 116],
            ],
        ];
    }

    // ---------------------------------------------------------------- CSV download from the search

    public function test_csv_download_from_a_filtered_search_contains_exactly_the_filtered_rows(): void
    {
        $filter = ['year_from' => '2020', 'matrixSearch' => [1], 'sourceSearch' => [2]];

        $searchResponse = $this->actingAs($this->user)->get($this->searchUrl($filter));
        $this->assertSearchShows($searchResponse, [108, 116]);

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $downloadUrl = route('empodat_suspect.search.download', ['query_log_id' => $queryLogId]);
        $searchResponse->assertSee('href="'.$downloadUrl.'"', false);

        $this->actingAs($this->user)->get($downloadUrl)->assertRedirect()->assertSessionHas('success');

        $export = ExportDownload::query()->firstOrFail();
        $this->assertSame('completed', $export->status);
        $this->assertSame(2, $export->record_count);
        $this->assertSame($this->user->id, $export->user_id);

        $csvResponse = $this->actingAs($this->user)->get(route('empodat_suspect.csv.download', ['filename' => $export->filename]));
        $csvResponse->assertOk()->assertDownload($export->filename);
        $this->assertStringContainsString('text/csv', (string) $csvResponse->headers->get('Content-Type'));

        $rows = $this->parseCsv((string) file_get_contents($csvResponse->getFile()->getPathname()));
        $header = array_shift($rows);
        $this->assertSame(['ID', 'Norman SUS ID', 'Substance Name'], array_slice($header, 0, 3));
        $this->assertCount(2, $rows);
        $this->assertSame(['108', 'NS90002', 'Bravo'], array_slice($rows[0], 0, 3));
        $this->assertSame(['116', 'NS90004', 'Delta'], array_slice($rows[1], 0, 3));
    }

    // ---------------------------------------------------------------- access

    public function test_user_without_the_role_is_refused_with_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('empodat_suspect.search.filter'))->assertForbidden();
        $this->actingAs($user)->get($this->searchUrl([]))->assertForbidden();
        $this->actingAs($user)->get(route('empodat_suspect.search.download', ['query_log_id' => 1]))->assertForbidden();
        $this->actingAs($user)->get(route('empodat_suspect.csv.download', ['filename' => 'any.csv']))->assertForbidden();
    }

    public function test_guest_is_refused_on_the_private_module(): void
    {
        $this->get(route('empodat_suspect.search.filter'))->assertForbidden();
        $this->get($this->searchUrl([]))->assertForbidden();
        $this->get(route('empodat_suspect.search.download', ['query_log_id' => 1]))->assertForbidden();
        $this->get(route('empodat_suspect.csv.download', ['filename' => 'any.csv']))->assertRedirect(route('login'));
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @return list<int>
     */
    private static function allIds(): array
    {
        return range(101, 120);
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function searchUrl(array $filter): string
    {
        return route('empodat_suspect.search.search', array_merge(['displayOption' => 0], $filter));
    }

    /**
     * The search must answer 200 without the error flash (a failed search redirects to the form), show the
     * total and show the show-link of exactly the expected rows.
     *
     * @param  list<int>  $expectedIds
     */
    private function assertSearchShows(TestResponse $response, array $expectedIds): void
    {
        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSee('Number of matched records:');
        $response->assertSee('<span class="ml-1 mr-1 font-bold">'.count($expectedIds).'</span>', false);

        foreach (self::allIds() as $id) {
            $link = 'href="'.route('empodat_suspect.search.show', $id).'"';

            if (in_array($id, $expectedIds, true)) {
                $response->assertSee($link, false);
            } else {
                $response->assertDontSee($link, false);
            }
        }
    }

    /**
     * Create the module, the role user, all lookups and the 20 sample rows; returns the role user.
     */
    private function seedSampleData(): User
    {
        DatabaseEntity::factory()->private()->create(['id' => 18, 'code' => 'empodat_suspect']);

        $role = Role::firstOrCreate(['name' => 'empodat_suspect', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole($role);

        DB::table('list_countries')->insert([
            ['id' => 1, 'code' => 'DE', 'name' => 'Germany'],
            ['id' => 2, 'code' => 'FR', 'name' => 'France'],
            ['id' => 3, 'code' => 'NA', 'name' => 'Narnia'],
        ]);
        DB::table('empodat_search_countries')->insert([
            ['id' => 1, 'country_id' => 1],
            ['id' => 2, 'country_id' => 2],
            ['id' => 3, 'country_id' => 3],
        ]);
        DB::table('list_matrices')->insert([
            ['id' => 1, 'name' => 'Water'],
            ['id' => 2, 'name' => 'Sediments'],
            ['id' => 3, 'name' => 'Moonrock'],
        ]);
        DB::table('empodat_search_matrices')->insert([
            ['id' => 1, 'matrix_id' => 1],
            ['id' => 2, 'matrix_id' => 2],
            ['id' => 3, 'matrix_id' => 3],
        ]);

        DB::table('empodat_stations')->insert([
            ['id' => 1, 'name' => 'Station One', 'short_sample_code' => 'S-1', 'country_id' => 1],
            ['id' => 2, 'name' => 'Station Two', 'short_sample_code' => 'S-2', 'country_id' => 2],
            ['id' => 3, 'name' => 'Station Three', 'short_sample_code' => 'S-3', 'country_id' => 1],
            ['id' => 4, 'name' => 'Station Four', 'short_sample_code' => 'S-4', 'country_id' => 2],
        ]);

        DB::table('files')->insert([
            ['id' => 1, 'name' => 'File A', 'database_entity_id' => 18],
            ['id' => 2, 'name' => 'File B', 'database_entity_id' => 18],
        ]);

        DB::table('susdat_categories')->insert([
            ['id' => 1, 'name' => 'Pesticides', 'abbreviation' => 'PEST'],
            ['id' => 2, 'name' => 'Pharmaceuticals', 'abbreviation' => 'PHAR'],
        ]);
        DB::table('suspect_list_exchange_sources')->insert([
            ['id' => 1, 'code' => 'SRC1', 'name' => 'Source One'],
            ['id' => 2, 'code' => 'SRC2', 'name' => 'Source Two'],
        ]);

        $substances = [501 => 'Alpha', 502 => 'Bravo', 503 => 'Charlie', 504 => 'Delta', 505 => 'Echo'];
        foreach ($substances as $id => $name) {
            Substance::factory()->create([
                'id' => $id,
                'code' => (string) (90000 + $id - 500),
                'name' => $name,
                'added_by' => $user->id,
            ]);
        }

        DB::table('susdat_category_substance')->insert([
            ['substance_id' => 501, 'category_id' => 1],
            ['substance_id' => 502, 'category_id' => 1],
            ['substance_id' => 503, 'category_id' => 2],
            ['substance_id' => 504, 'category_id' => 2],
        ]);
        DB::table('susdat_source_substance')->insert([
            ['substance_id' => 501, 'source_id' => 1],
            ['substance_id' => 502, 'source_id' => 2],
            ['substance_id' => 503, 'source_id' => 1],
            ['substance_id' => 504, 'source_id' => 2],
        ]);

        $ipMaxBySubstanceAndStation = [
            501 => [1 => 0.90, 2 => 0.70, 3 => 0.55, 4 => 0.30],
            502 => [1 => 0.75, 2 => 0.95, 3 => 0.10, 4 => 0.60],
            503 => [1 => 0.85, 2 => 0.20, 3 => 0.40, 4 => 0.65],
            504 => [1 => 1.00, 2 => 0.52, 3 => 0.35, 4 => 0.05],
            505 => [1 => 0.80, 2 => 0.58, 3 => 0.45, 4 => 0.15],
        ];
        $fileBySubstanceAndStation = [
            501 => [1 => 1, 2 => 1, 3 => 2, 4 => 2],
            502 => [1 => 1, 2 => 2, 3 => 1, 4 => 2],
            503 => [1 => 2, 2 => 1, 3 => 2, 4 => 1],
            504 => [1 => 1, 2 => 2, 3 => 1, 4 => 2],
            505 => [1 => 1, 2 => 2, 3 => 1, 4 => 2],
        ];

        $rows = [];
        foreach ($ipMaxBySubstanceAndStation as $substanceId => $ipMaxByStation) {
            foreach ($ipMaxByStation as $stationId => $ipMax) {
                $rows[] = [
                    'id' => 101 + 4 * ($substanceId - 501) + ($stationId - 1),
                    'is_numeric_concentration' => true,
                    'file_id' => $fileBySubstanceAndStation[$substanceId][$stationId],
                    'substance_id' => $substanceId,
                    'station_id' => $stationId,
                    'concentration' => 1.5,
                    'ip_max' => $ipMax,
                    'units' => 'ng/L',
                ];
            }
        }
        DB::table('empodat_suspect_main')->insert($rows);

        DB::table('empodat_main')->insert([
            ['id' => 1, 'station_id' => 1, 'matrix_id' => 1, 'sampling_date_year' => 2018],
            ['id' => 2, 'station_id' => 2, 'matrix_id' => 2, 'sampling_date_year' => 2022],
            ['id' => 3, 'station_id' => 3, 'matrix_id' => 2, 'sampling_date_year' => 2020],
            ['id' => 4, 'station_id' => 4, 'matrix_id' => 1, 'sampling_date_year' => 2020],
        ]);

        DB::statement('
            INSERT INTO empodat_suspect_stations_helper (station_id, country_id, max_ip_confidence, suspect_measurement_count)
            SELECT DISTINCT
                esm.station_id,
                es.country_id,
                MAX(esm.ip_max) as max_ip_confidence,
                COUNT(esm.id) as suspect_measurement_count
            FROM empodat_suspect_main esm
            INNER JOIN empodat_stations es ON esm.station_id = es.id
            WHERE esm.station_id IS NOT NULL
            GROUP BY esm.station_id, es.country_id
        ');
        DB::statement('REFRESH MATERIALIZED VIEW empodat_suspect_station_filters');

        return $user;
    }

    /**
     * Parse CSV text (BOM stripped) into rows of columns.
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

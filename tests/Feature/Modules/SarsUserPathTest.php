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
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The path of a user through the SARS module: home, search form, search, record detail, CSV download.
 *
 * Sample data: one record (id 1) from Germany, matrix Water, sampled in 2020.
 */
class SarsUserPathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'sars', 'number_of_records' => 1]);

        DB::table('sars_cov_main')->insert([
            'id' => 1,
            'name_of_country' => 'Germany',
            'sample_matrix' => 'Water',
            'data_provider' => 'Sample Provider',
            'station_name' => 'Sample Station',
            'sample_from_year' => 2020,
            'sample_from_month' => 5,
            'sample_from_day' => 17,
        ]);
    }

    public function test_user_goes_from_home_through_search_and_detail_to_the_csv_download(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('sars.home.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('sars.search.filter')));

        $this->searchAndDownloadCsv($user, ['countrySearch' => ['Germany']]);
    }

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function yearFilterProvider(): array
    {
        return [
            'year from' => [['year_from' => '2019']],
            'year to' => [['year_to' => '2021']],
            'year from and to' => [['year_from' => '2019', 'year_to' => '2021']],
        ];
    }

    /**
     * @param  array<string, string>  $yearFilter
     */
    #[DataProvider('yearFilterProvider')]
    public function test_search_with_years_and_its_csv_download_work(array $yearFilter): void
    {
        $this->searchAndDownloadCsv(User::factory()->create(), $yearFilter);
    }

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->assertPageOk($this->get($this->searchUrl(['countrySearch' => ['Germany']])));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $response = $this->get(route('sars.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::query()->count());
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function searchAndDownloadCsv(User $user, array $filter): void
    {
        $results = $this->actingAs($user)->get($this->searchUrl($filter));
        $this->assertPageOk($results);

        $detailUrl = route('sars.search.show', 1);
        $results->assertSee('href="'.$detailUrl.'"', false);
        $this->assertPageOk($this->actingAs($user)->get($detailUrl));

        $this->assertSame(1, preg_match('#href="([^"]*/search/downloadjob/\d+)"#', (string) $results->getContent(), $matches));
        $start = $this->actingAs($user)->get($matches[1]);
        $start->assertRedirect();
        $start->assertSessionMissing('error');

        $csv = $this->actingAs($user)->get((string) $start->headers->get('Location'));
        $csv->assertOk();
        $csv->assertDownload();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
    }

    /**
     * @param  array<string, mixed>  $filter
     */
    private function searchUrl(array $filter): string
    {
        return route('sars.search.search', array_merge(['displayOption' => 0], $filter));
    }

    private function assertPageOk(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }
}

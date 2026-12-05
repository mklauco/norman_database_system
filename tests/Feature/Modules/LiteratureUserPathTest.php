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
 * The path of a user through the Literature module: home, search form, search, record detail, CSV download.
 *
 * Sample data: one literature record (id 1) from Germany.
 */
class LiteratureUserPathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'literature', 'number_of_records' => 1]);

        DB::table('list_countries')->insert(['id' => 1, 'code' => 'DE', 'name' => 'Germany']);
        DB::table('literature_temp_main')->insert(['id' => 1, 'country_id' => 1]);
    }

    public function test_user_goes_from_home_through_search_and_detail_to_the_csv_download(): void
    {
        $user = User::factory()->create();

        $this->assertPageOk($this->actingAs($user)->get(route('literature.home.index')));
        $this->assertPageOk($this->actingAs($user)->get(route('literature.search.filter')));

        $results = $this->actingAs($user)->get($this->searchUrl());
        $this->assertPageOk($results);

        $detailUrl = route('literature.search.show', 1);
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

    public function test_guest_is_refused_the_csv_download(): void
    {
        $this->assertPageOk($this->get($this->searchUrl()));

        $queryLogId = (int) QueryLog::query()->orderByDesc('id')->value('id');
        $response = $this->get(route('literature.search.download', ['query_log_id' => $queryLogId]));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertSame(0, ExportDownload::query()->count());
    }

    private function searchUrl(): string
    {
        return route('literature.search.search', ['displayOption' => 0, 'countrySearch' => [1]]);
    }

    private function assertPageOk(TestResponse $response): void
    {
        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }
}

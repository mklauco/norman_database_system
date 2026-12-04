<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Models\Backend\ExportDownload;
use App\Models\Backend\QueryLog;
use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * The SUSDAT user path: the landing page is the search form, a search by source lists the substance with a link
 * to its detail page, a logged-in user gets a CSV file from the results page and a guest does not.
 *
 * Sample data: one source (SRC1) and one substance (id 501) linked to it.
 */
class SusdatUserPathTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');

        DatabaseEntity::factory()->public()->create(['code' => 'susdat']);
        $this->user = User::factory()->create();

        DB::table('suspect_list_exchange_sources')->insert([
            'id' => 1,
            'code' => 'SRC1',
            'name' => 'Source One',
            'order' => 1,
            'show' => 1,
        ]);
        Substance::factory()->create(['id' => 501, 'code' => '90001', 'name' => 'Alpha', 'added_by' => $this->user->id]);
        DB::table('susdat_source_substance')->insert(['substance_id' => 501, 'source_id' => 1]);
    }

    public function test_landing_page_opens_the_search_form(): void
    {
        $response = $this->get(route('substances.search.filter'));

        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
        $response->assertSee(route('substances.search.search'), false);
    }

    public function test_list_of_all_substances_opens(): void
    {
        $response = $this->get(route('substances.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertSessionMissing('failure');
    }

    public function test_search_by_source_lists_the_substance_and_its_detail_link_opens(): void
    {
        $results = $this->get($this->searchUrl());

        $results->assertOk();
        $results->assertSessionMissing('error');
        $results->assertSessionMissing('failure');
        $detailUrl = route('substances.show', 501);
        $results->assertSee('href="'.$detailUrl.'"', false);

        $detail = $this->get($detailUrl);

        $detail->assertOk();
        $detail->assertSessionMissing('error');
        $detail->assertSessionMissing('failure');
    }

    public function test_logged_in_user_follows_the_csv_link_and_gets_a_csv_file(): void
    {
        $results = $this->actingAs($this->user)->get($this->searchUrl());
        $results->assertOk();
        $results->assertSessionMissing('error');

        $startUrl = route('susdat.csv.start', ['query_log_id' => (int) QueryLog::query()->orderByDesc('id')->value('id')]);
        $results->assertSee('href="'.$startUrl.'"', false);

        $start = $this->actingAs($this->user)->get($startUrl);
        $start->assertSessionMissing('error');
        $filename = (string) ExportDownload::query()->firstOrFail()->filename;
        $start->assertRedirect(route('susdat.csv.download', ['filename' => $filename]));

        $file = $this->actingAs($this->user)->get(route('susdat.csv.download', ['filename' => $filename]));

        $file->assertOk();
        $file->assertDownload($filename);
        $this->assertStringContainsString('text/csv', (string) $file->headers->get('Content-Type'));
    }

    public function test_guest_sees_no_csv_link_and_is_refused_the_csv(): void
    {
        $results = $this->get($this->searchUrl());
        $results->assertOk();
        $results->assertDontSee(route('susdat.csv.start', ['query_log_id' => 1]), false);

        $this->get(route('susdat.csv.start', ['query_log_id' => (int) QueryLog::query()->orderByDesc('id')->value('id')]))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame(0, ExportDownload::count());
    }

    private function searchUrl(): string
    {
        return route('substances.search.search', ['searchSource' => 1, 'sourcesSearch' => [1]]);
    }
}

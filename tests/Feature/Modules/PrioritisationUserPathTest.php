<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Models\Backend\ExportDownload;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The web path through the Prioritisation module: home, the list of a dataset,
 * the detail page reached through the link on the list, the CSV download.
 *
 * Every dataset gets two sample rows with ids 11 and 12, whose own number column
 * (pri_no / pri_nr / pri_id) differs from the id, so a wrong link would not resolve.
 */
class PrioritisationUserPathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Storage::fake('local');
        DatabaseEntity::factory()->public()->create(['code' => 'prioritisation']);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function datasets(): array
    {
        return [
            'monitoring danube' => ['monitoring-danube', 'prioritisation_monitoring_danube'],
            'monitoring scarce' => ['monitoring-scarce', 'prioritisation_monitoring_scarce'],
            'modelling danube' => ['modelling-danube', 'prioritisation_modelling_danube'],
            'modelling scarce' => ['modelling-scarce', 'prioritisation_modelling_scarce'],
        ];
    }

    public function test_module_home_opens(): void
    {
        $response = $this->actingAs(User::factory()->create())->get(route('prioritisationhome.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
    }

    #[DataProvider('datasets')]
    public function test_list_opens_and_its_detail_link_opens_the_record(string $dataset, string $table): void
    {
        $this->seedRows($table);
        $user = User::factory()->create();

        $list = $this->actingAs($user)->get(route("prioritisation.{$dataset}.index"));

        $list->assertOk();
        $list->assertSessionMissing('error');

        foreach ([11, 12] as $id) {
            $routeKey = $dataset === 'monitoring-scarce' ? 900 + $id : $id;
            $detailUrl = route("prioritisation.{$dataset}.show", $routeKey);
            $list->assertSee('href="'.$detailUrl.'"', false);

            $detail = $this->actingAs($user)->get($detailUrl);

            $detail->assertOk();
            $detail->assertSessionMissing('error');
        }
    }

    #[DataProvider('datasets')]
    public function test_logged_in_user_downloads_the_csv(string $dataset, string $table): void
    {
        $this->seedRows($table);

        $response = $this->actingAs(User::factory()->create())->get(route("prioritisation.{$dataset}.csv"));

        $response->assertOk();
        $response->assertSessionMissing('error');
        $response->assertDownload();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertDatabaseHas('export_downloads', [
            'database_key' => 'prioritisation_'.str_replace('-', '_', $dataset),
            'status' => 'completed',
        ]);
        $this->assertSame(1, ExportDownload::query()->count());
    }

    #[DataProvider('datasets')]
    public function test_guest_is_sent_to_login_instead_of_the_csv(string $dataset, string $table): void
    {
        $this->seedRows($table);

        $this->get(route("prioritisation.{$dataset}.csv"))->assertRedirect(route('login'));

        $this->assertSame(0, ExportDownload::query()->count());
    }

    private function seedRows(string $table): void
    {
        $now = now();

        foreach ([11, 12] as $id) {
            $number = 900 + $id;

            $row = match ($table) {
                'prioritisation_monitoring_danube' => [
                    'pri_no' => $number,
                    'pri_substance' => "Danube monitoring {$id}",
                    'pri_cas_no' => '50-00-0',
                    'pri_position_prioritisation_2014' => '1',
                    'pri_category' => 1,
                    'pri_no_of_sites_where_mecsite_pnec' => 3,
                    'pri_mecsite_max' => 1.5,
                    'pri_95th_mecsite' => 1.25,
                    'pri_lowest_pnec' => 0.5,
                    'pri_reference_key_study' => 'Study',
                    'pri_pnec_type' => 'chronic',
                    'pri_species' => 'Daphnia',
                    'pri_af' => 10,
                    'pri_extent_of_exceedence' => 2.5,
                    'pri_score_eoe' => 1.5,
                    'pri_score_foe' => 2.5,
                    'pri_final_score' => 3.5,
                ],
                'prioritisation_monitoring_scarce' => [
                    'pri_nr' => $number,
                    'pri_use_for_priority_list' => 'yes',
                    'pri_substance' => "Scarce monitoring {$id}",
                    'pri_cas_no' => '50-00-0',
                    'pri_no_sites_new' => 5,
                    'pri_no_sites_where_mecsite_pnec_new' => 2,
                    'pri_mec95_new' => 1.5,
                    'pri_mecsite_max_new' => 2.5,
                    'pri_loq_min' => 0.1,
                    'pri_cat' => 1,
                    'pri_lowest_pnec' => 0.5,
                    'pri_pnec_type' => 'chronic',
                    'pri_reference_pnec' => 'Reference',
                    'pri_max_exceedance' => 3.5,
                    'pri_extent_of_exceedence' => 2.5,
                    'pri_score_eoe' => 1.5,
                    'pri_score_foe' => 2.5,
                    'pri_score_total' => 4.0,
                    'pri_loq_exceedance' => 0.5,
                    'pri_substance_new' => "Scarce monitoring {$id}",
                    'pri_no_of_sites_mecsite_pnec_new' => 2,
                ],
                default => [
                    'pri_id' => $number,
                    'pri_cas' => '50-00-0',
                    'pri_name' => "Modelled {$id}",
                    'pri_emissions' => 'yes',
                    'pri_correct' => 'yes',
                    'pri_score1' => 0.5,
                    'pri_score2' => 0.5,
                    'pri_score3' => 0.5,
                    'pri_score4' => 0.5,
                    'pri_score5' => 0.5,
                ],
            };

            DB::table($table)->insert($row + ['id' => $id, 'created_at' => $now, 'updated_at' => $now]);
        }
    }
}

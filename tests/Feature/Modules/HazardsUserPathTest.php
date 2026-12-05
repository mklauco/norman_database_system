<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The web path through the private Hazards module for a user with the role hazards:
 * home, the three search forms (data, derivation, classification), a search with a sample
 * substance and the detail page reached through the link on the results.
 *
 * Sample data: one SusDat substance "Hazardsol" with one active physchem row (id 7001,
 * a water solubility property). The module has no export.
 */
class HazardsUserPathTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Substance $substance;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Cache::flush();
        DatabaseEntity::factory()->private()->create(['code' => 'hazards']);
        Role::firstOrCreate(['name' => 'hazards', 'guard_name' => 'web']);

        $this->user = User::factory()->create();
        $this->user->assignRole('hazards');

        $this->substance = Substance::factory()->create(['name' => 'Hazardsol']);

        DB::table('hazards_comptox_substance_data')->insert([
            'id' => 7001,
            'data_domain' => 'physchem',
            'source_key' => 'user-path-7001',
            'source_record_type' => 'property',
            'susdat_substance_id' => $this->substance->id,
            'substance_name' => 'Hazardsol',
            'norman_parameter_name' => 'Water Solubility',
            'value_assessment_index' => 2.5,
            'test_type' => '2',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_module_home_opens(): void
    {
        $response = $this->actingAs($this->user)->get(route('hazardshome.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('hazards.data.search.filter'))->assertRedirect(route('login'));
    }

    public function test_data_search_form_opens_and_search_shows_the_sample_with_its_detail_link(): void
    {
        $form = $this->actingAs($this->user)->get(route('hazards.data.search.filter'));
        $form->assertOk();
        $form->assertSessionMissing('error');

        $results = $this->actingAs($this->user)->get(route('hazards.data.search.search', ['substances' => [$this->substance->id]]));

        $results->assertOk();
        $results->assertSessionMissing('error');
        $results->assertSessionMissing('failure');
        $results->assertSessionMissing('info');
        $results->assertSee('Hazardsol');

        $detailUrl = route('hazards.data.form', 7001);
        $results->assertSee('href="'.$detailUrl.'"', false);

        $detail = $this->actingAs($this->user)->get($detailUrl);
        $detail->assertOk();
        $detail->assertSessionMissing('error');
    }

    public function test_data_search_summary_layout_shows_the_sample(): void
    {
        $results = $this->actingAs($this->user)->get(route('hazards.data.search.search', [
            'substances' => [$this->substance->id],
            'displayLayout' => 'summary',
        ]));

        $results->assertOk();
        $results->assertSessionMissing('error');
        $results->assertSessionMissing('failure');
        $results->assertSessionMissing('info');
        $results->assertSee('Hazardsol');
    }

    public function test_derivation_form_opens_and_search_leads_to_the_substance_page(): void
    {
        $form = $this->actingAs($this->user)->get(route('hazards.derivation.search.filter'));
        $form->assertOk();
        $form->assertSessionMissing('error');

        $search = $this->actingAs($this->user)->get(route('hazards.derivation.search.search', ['substances' => [$this->substance->id]]));
        $search->assertRedirect(route('hazards.derivation.index', $this->substance->id));
        $search->assertSessionMissing('error');
        $search->assertSessionMissing('info');

        $page = $this->actingAs($this->user)->get(route('hazards.derivation.index', $this->substance->id));
        $page->assertOk();
        $page->assertSessionMissing('error');
    }

    public function test_classification_form_opens_and_search_leads_to_the_substance_page(): void
    {
        $form = $this->actingAs($this->user)->get(route('hazards.classification.search.filter'));
        $form->assertOk();
        $form->assertSessionMissing('error');

        $search = $this->actingAs($this->user)->get(route('hazards.classification.search.search', ['substances' => [$this->substance->id]]));
        $search->assertRedirect(route('hazards.classification.index', $this->substance->id));
        $search->assertSessionMissing('error');
        $search->assertSessionMissing('info');

        $page = $this->actingAs($this->user)->get(route('hazards.classification.index', $this->substance->id));
        $page->assertOk();
        $page->assertSessionMissing('error');
    }
}

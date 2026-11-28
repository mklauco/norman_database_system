<?php

declare(strict_types=1);

namespace Tests\Feature\Bioactivity;

use App\Models\DatabaseEntity;
use App\Models\Susdat\Substance;
use App\Models\User;
use Database\Seeders\Bioactivity\BioactivitySetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Spatie\SimpleExcel\SimpleExcelReader;
use Tests\TestCase;

class BioactivityModuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_bioactivity_setup_seeder_creates_private_module_and_role(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $this->seed(BioactivitySetupSeeder::class);

        $this->assertSame(1, Role::query()->where('name', 'bioactivity')->count());
        $this->assertSame(1, DatabaseEntity::query()->where('code', 'bioactivity')->count());
        $this->assertDatabaseHas('database_entities', [
            'code' => 'bioactivity',
            'name' => 'Bioactivity',
            'dashboard_route_name' => 'bioactivity.home.index',
            'is_public' => false,
            'show_in_dashboard' => true,
            'has_templates' => true,
        ]);
    }

    public function test_user_with_bioactivity_role_can_view_module_home(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('bioactivity');

        $this->actingAs($user)
            ->get(route('bioactivity.home.index'))
            ->assertOk()
            ->assertSee('NORMAN Bioactivity Database')
            ->assertSee(route('bioactivity.search.filter'))
            ->assertSee('DCT Download');
    }

    public function test_user_without_bioactivity_role_cannot_view_module_home(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('bioactivity.home.index'))
            ->assertForbidden();
    }

    public function test_database_directory_refreshes_bioactivity_record_count(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('bioactivity');
        $substance = Substance::factory()->create();

        DB::table('bioactivities')->insert([
            ['substance_id' => $substance->id],
            ['substance_id' => $substance->id],
        ]);

        $this->actingAs($user)->get(route('home'))->assertOk();

        $this->assertSame(
            2,
            DatabaseEntity::query()->where('code', 'bioactivity')->firstOrFail()->number_of_records
        );
    }

    public function test_bioactivity_search_results_and_record_are_accessible(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('bioactivity');
        $substance = Substance::factory()->create();
        $id = DB::table('bioactivities')->insertGetId([
            'substance_id' => $substance->id,
            'substance_name' => 'Bioactivity test substance',
        ]);

        $this->actingAs($user)->get(route('bioactivity.search.filter'))
            ->assertOk()
            ->assertSee(route('bioactivity.search.results'));

        $this->actingAs($user)->post(route('bioactivity.search.results'))
            ->assertOk()
            ->assertSee('Bioactivity test substance')
            ->assertSee('XLSX Export')
            ->assertSee(route('bioactivity.search.show', $id));

        $this->actingAs($user)->get(route('bioactivity.search.show', $id))
            ->assertOk()
            ->assertSee($substance->prefixed_code)
            ->assertSee('Bioactivity test substance');
    }

    public function test_user_without_role_cannot_access_search_or_records(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $substance = Substance::factory()->create();
        $id = DB::table('bioactivities')->insertGetId(['substance_id' => $substance->id]);

        $this->actingAs($user)->get(route('bioactivity.search.filter'))->assertForbidden();
        $this->actingAs($user)->post(route('bioactivity.search.results'))->assertForbidden();
        $this->actingAs($user)->get(route('bioactivity.search.show', $id))->assertForbidden();
    }

    public function test_search_results_show_icon_and_id_links_to_record_details(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('bioactivity');
        $substance = Substance::factory()->create();
        DB::table('bioactivities')->insert(['id' => 12345, 'substance_id' => $substance->id]);

        $response = $this->actingAs($user)->post(route('bioactivity.search.results'))->assertOk();
        $html = $response->getContent();

        $this->assertMatchesRegularExpression(
            '~<a href="'.preg_quote(route('bioactivity.search.show', 12345), '~').'"[^>]*target="_blank"[^>]*>\s*<i class="fas fa-search"~',
            $html
        );
        $this->assertMatchesRegularExpression(
            '~<a href="'.preg_quote(route('bioactivity.search.show', 12345), '~').'"[^>]*target="_blank"[^>]*class="font-mono link-lime-text">12 345</a>~',
            $html
        );
    }

    public function test_xlsx_export_includes_all_filtered_records_and_detail_field_names(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('bioactivity');
        $substance = Substance::factory()->create(['code' => 'BIOACTIVITY-EXPORT']);
        $otherSubstance = Substance::factory()->create();

        foreach (range(1, 55) as $recordNumber) {
            DB::table('bioactivities')->insert([
                'substance_id' => $substance->id,
                'substance_name' => 'Export record '.$recordNumber,
                'data_source' => 'Bioactivity source',
            ]);
        }

        DB::table('bioactivities')->insert([
            'substance_id' => $otherSubstance->id,
            'substance_name' => 'Excluded record',
        ]);

        $response = $this->actingAs($user)
            ->post(route('bioactivity.search.export'), [
                'criteria' => 'AND',
                'compounds' => [$substance->id],
            ])
            ->assertOk();

        $this->assertStringContainsString(
            'bioactivity_search_',
            (string) $response->headers->get('content-disposition')
        );

        $path = $response->baseResponse->getFile()->getPathname();

        try {
            $rows = SimpleExcelReader::create($path)->getRows()->all();

            $this->assertCount(55, $rows);
            $this->assertSame('NSBIOACTIVITY-EXPORT', $rows[0]['Substance ID']);
            $this->assertSame('Bioactivity source', $rows[0]['Data source']);
            $this->assertArrayHasKey('Record ID', $rows[0]);
            $this->assertArrayHasKey('Title of publication', $rows[0]);
            $this->assertSame(
                [],
                array_filter($rows, fn (array $row): bool => $row['Substance name'] === 'Excluded record')
            );
        } finally {
            File::delete($path);
        }
    }

    public function test_user_without_role_cannot_export_bioactivity_results(): void
    {
        $this->seed(BioactivitySetupSeeder::class);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('bioactivity.search.export'))
            ->assertForbidden();
    }

    public function test_registration_migration_creates_private_module_with_valid_route(): void
    {
        DatabaseEntity::factory()->create(['code' => 'another_module']);

        $migration = require database_path('migrations/2026_11_28_234301_register_bioactivity_dashboard_entity.php');
        $migration->up();

        $this->assertDatabaseHas('database_entities', [
            'code' => 'bioactivity',
            'dashboard_route_name' => 'bioactivity.home.index',
            'is_public' => false,
        ]);
    }

    public function test_repair_migration_updates_old_route_without_changing_visibility(): void
    {
        $entity = DatabaseEntity::factory()->public()->create([
            'code' => 'bioactivity',
            'dashboard_route_name' => 'bioactivity.home',
        ]);
        $other = DatabaseEntity::factory()->create([
            'code' => 'another_module',
            'dashboard_route_name' => 'bioactivity.home',
        ]);

        $migration = require database_path('migrations/2026_11_29_000000_repair_bioactivity_dashboard_route.php');
        $migration->up();

        $this->assertSame('bioactivity.home.index', $entity->refresh()->dashboard_route_name);
        $this->assertTrue($entity->is_public);
        $this->assertSame('bioactivity.home', $other->refresh()->dashboard_route_name);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Modules;

use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The Microplastics module only has its intro page.
 */
class MicroplasticsUserPathTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        DatabaseEntity::factory()->private()->create(['code' => 'microplastics']);
    }

    public function test_intro_page_opens_for_the_role_user(): void
    {
        Role::firstOrCreate(['name' => 'microplastics', 'guard_name' => 'web']);
        $user = User::factory()->create();
        $user->assignRole('microplastics');

        $response = $this->actingAs($user)->get(route('microplastics.home.index'));

        $response->assertOk();
        $response->assertSessionMissing('error');
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get(route('microplastics.home.index'))->assertRedirect(route('login'));
    }
}

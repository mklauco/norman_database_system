<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Covers the module cards on the landing page (route "home"), including
 * DatabaseDirectoryController::canUserAccessModule().
 */
class LandingPageTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVATE_ROLE = 'landing_private_module';

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => self::PRIVATE_ROLE, 'guard_name' => 'web']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeModule(string $name, array $attributes = []): DatabaseEntity
    {
        return DatabaseEntity::factory()->create(array_merge([
            'name' => $name,
            'dashboard_route_name' => 'home',
        ], $attributes));
    }

    private function makePrivateModule(string $name): DatabaseEntity
    {
        return $this->makeModule($name, [
            'is_public' => false,
            'code' => self::PRIVATE_ROLE,
        ]);
    }

    public function test_guest_sees_public_module_shown_in_dashboard(): void
    {
        $this->makeModule('Public Landing Module Alpha');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Public Landing Module Alpha');
    }

    public function test_guest_does_not_see_private_module(): void
    {
        $this->makePrivateModule('Private Landing Module Beta');

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Private Landing Module Beta');
    }

    public function test_module_hidden_from_dashboard_is_not_shown(): void
    {
        $this->makeModule('Hidden Landing Module Gamma', ['show_in_dashboard' => false]);

        $this->get(route('home'))
            ->assertOk()
            ->assertDontSee('Hidden Landing Module Gamma');
    }

    public function test_user_with_module_role_sees_private_module(): void
    {
        $this->makePrivateModule('Private Landing Module Delta');
        $user = User::factory()->create();
        $user->assignRole(self::PRIVATE_ROLE);

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Private Landing Module Delta');
    }

    public function test_user_without_module_role_does_not_see_private_module(): void
    {
        $this->makePrivateModule('Private Landing Module Epsilon');
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee('Private Landing Module Epsilon');
    }

    public function test_user_without_module_role_still_sees_public_module(): void
    {
        $this->makeModule('Public Landing Module Zeta');
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Public Landing Module Zeta');
    }

    public function test_admin_sees_private_module(): void
    {
        $this->makePrivateModule('Private Landing Module Eta');
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Private Landing Module Eta');
    }

    public function test_super_admin_sees_private_module(): void
    {
        $this->makePrivateModule('Private Landing Module Theta');
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertSee('Private Landing Module Theta');
    }

    public function test_admin_does_not_see_module_hidden_from_dashboard(): void
    {
        $this->makeModule('Hidden Landing Module Iota', [
            'is_public' => false,
            'code' => self::PRIVATE_ROLE,
            'show_in_dashboard' => false,
        ]);
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)->get(route('home'))
            ->assertOk()
            ->assertDontSee('Hidden Landing Module Iota');
    }
}

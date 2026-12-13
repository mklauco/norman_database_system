<?php

declare(strict_types=1);

namespace Tests\Feature\Authorization;

use App\Http\Middleware\CheckModuleAccess;
use App\Models\DatabaseEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Locks down the access matrix for app/Http/Middleware/CheckModuleAccess.php.
 *
 * The middleware controls whether a request reaches a module based on:
 *   1. Module's database_entities.is_public flag
 *   2. User's authentication state
 *   3. User's roles (super_admin, admin, or the per-module role)
 *
 * A regression here means either data leakage (private module exposed) or
 * legitimate users locked out. The first 8 tests cover the full matrix on a probe route; the data-driven
 * tests then assert that every real module route group actually carries the
 * middleware, so a route that loses the check fails the build.
 */
class ModuleAccessTest extends TestCase
{
    use RefreshDatabase;

    private const MODULE_CODE = 'test_module';

    private const MODULE_ROLE = 'test_module_role';

    private const PROBE_PATH = '/__probe/module-access';

    protected function setUp(): void
    {
        parent::setUp();

        // Register a synthetic route guarded by the middleware so we can
        // exercise it without depending on which real routes happen to use it.
        Route::middleware(['web', CheckModuleAccess::class.':'.self::MODULE_CODE.','.self::MODULE_ROLE])
            ->get(self::PROBE_PATH, fn () => response('ok', 200));

        // Seed the roles the middleware checks against.
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => self::MODULE_ROLE, 'guard_name' => 'web']);
    }

    public function test_public_module_accessible_by_guest(): void
    {
        DatabaseEntity::factory()->public()->create(['code' => self::MODULE_CODE]);

        $this->get(self::PROBE_PATH)->assertStatus(200);
    }

    public function test_public_module_accessible_by_authenticated_user_without_role(): void
    {
        DatabaseEntity::factory()->public()->create(['code' => self::MODULE_CODE]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(200);
    }

    public function test_private_module_blocked_for_guest(): void
    {
        DatabaseEntity::factory()->private()->create(['code' => self::MODULE_CODE]);

        $this->get(self::PROBE_PATH)->assertStatus(403);
    }

    public function test_private_module_blocked_for_user_without_role(): void
    {
        DatabaseEntity::factory()->private()->create(['code' => self::MODULE_CODE]);
        $user = User::factory()->create();

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(403);
    }

    public function test_private_module_accessible_by_user_with_role(): void
    {
        DatabaseEntity::factory()->private()->create(['code' => self::MODULE_CODE]);
        $user = User::factory()->create();
        $user->assignRole(self::MODULE_ROLE);

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(200);
    }

    public function test_admin_can_access_any_private_module(): void
    {
        DatabaseEntity::factory()->private()->create(['code' => self::MODULE_CODE]);
        $user = User::factory()->create();
        $user->assignRole('admin');

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(200);
    }

    public function test_super_admin_can_access_any_private_module(): void
    {
        DatabaseEntity::factory()->private()->create(['code' => self::MODULE_CODE]);
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(200);
    }

    public function test_module_access_returns_403_for_unknown_module(): void
    {
        // No DatabaseEntity row created for self::MODULE_CODE.
        $user = User::factory()->create();
        $user->assignRole('super_admin');

        $this->actingAs($user)->get(self::PROBE_PATH)->assertStatus(403);
    }

    /**
     * Every module whose visibility is governed by database_entities.is_public.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}> label => [code, role, uri prefix, home route name]
     */
    public static function moduleCodes(): array
    {
        return [
            'susdat' => ['susdat', 'susdat', 'susdat', 'substances.search.filter'],
            'empodat' => ['empodat', 'empodat', 'empodat', 'codhome.index'],
            'ecotox' => ['ecotox', 'ecotox', 'ecotox', 'ecotoxhome.index'],
            'sle' => ['sle', 'sle', 'sle', 'slehome.index'],
            'arbg' => ['arbg', 'arbg', 'arbg', 'arbghome.index'],
            'indoor' => ['indoor', 'indoor', 'indoor', 'indoorhome.index'],
            'passive' => ['passive', 'passive', 'passive', 'passivehome.index'],
            'bioassay' => ['bioassay', 'bioassay', 'bioassays', 'bioassayhome.index'],
            'sars' => ['sars', 'sars', 'sars', 'sars.home.index'],
            'literature' => ['literature', 'literature', 'literature', 'literature.home.index'],
            'empodat_suspect' => ['empodat_suspect', 'empodat_suspect', 'empodat_suspect', 'empodat_suspect.home.index'],
            'factsheets' => ['factsheets', 'factsheets', 'factsheets', 'factsheets.home.index'],
            'prioritisation' => ['prioritisation', 'prioritisation', 'prioritisation', 'prioritisationhome.index'],
        ];
    }

    #[DataProvider('moduleCodes')]
    public function test_every_get_route_of_the_module_carries_module_access_middleware(string $code, string $role, string $prefix): void
    {
        $expected = "module.access:{$code},{$role}";

        $moduleRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RoutingRoute $route): bool => in_array('GET', $route->methods(), true)
                && ($route->uri() === $prefix || str_starts_with($route->uri(), $prefix.'/')));

        $this->assertNotEmpty($moduleRoutes, "No GET routes found under prefix {$prefix}.");

        foreach ($moduleRoutes as $route) {
            $this->assertContains(
                $expected,
                $route->gatherMiddleware(),
                "GET /{$route->uri()} is missing middleware {$expected}."
            );
        }
    }

    /**
     * Modules whose home a guest reaches without login. EMPODAT Suspect requires login, so a guest is redirected there.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function modulesWithoutLoginRequirement(): array
    {
        return array_diff_key(self::moduleCodes(), ['empodat_suspect' => true]);
    }

    #[DataProvider('modulesWithoutLoginRequirement')]
    public function test_private_module_home_is_forbidden_for_guest(string $code, string $role, string $prefix, string $homeRoute): void
    {
        DatabaseEntity::factory()->private()->create(['code' => $code]);

        $this->get(route($homeRoute))->assertForbidden();
    }

    #[DataProvider('moduleCodes')]
    public function test_private_module_home_is_forbidden_for_user_without_role(string $code, string $role, string $prefix, string $homeRoute): void
    {
        DatabaseEntity::factory()->private()->create(['code' => $code]);

        $this->actingAs(User::factory()->create())->get(route($homeRoute))->assertForbidden();
    }

    #[DataProvider('moduleCodes')]
    public function test_public_module_home_is_not_forbidden_for_guest(string $code, string $role, string $prefix, string $homeRoute): void
    {
        DatabaseEntity::factory()->public()->create(['code' => $code]);

        $this->assertNotSame(403, $this->get(route($homeRoute))->getStatusCode());
    }
}

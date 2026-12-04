<?php

declare(strict_types=1);

namespace Tests\Feature\Backend;

use App\Models\Backend\ServerPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServerStatsAndPaymentsVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const STATS_MARKER = 'Disk Space';

    private const DASHBOARD_PAYMENT_MARKER = 'Paid until';

    private const SETTINGS_PAYMENT_MARKER = 'Payment status and timeline';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        foreach (['super_admin', 'admin', 'user', 'user_manager', 'server_payment_admin', 'server_payment_viewer'] as $name) {
            Role::firstOrCreate(['name' => $name]);
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function dashboardProvider(): array
    {
        return [
            'user' => ['user', false, false],
            'admin' => ['admin', false, false],
            'user_manager' => ['user_manager', false, false],
            'super_admin' => ['super_admin', true, true],
            'server_payment_admin' => ['server_payment_admin', false, true],
            'server_payment_viewer' => ['server_payment_viewer', true, true],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: int, 2: bool, 3: bool}>
     */
    public static function systemSettingsProvider(): array
    {
        return [
            'user' => ['user', 403, false, false],
            'admin' => ['admin', 200, false, false],
            'user_manager' => ['user_manager', 200, false, false],
            'super_admin' => ['super_admin', 200, true, true],
            'server_payment_admin' => ['server_payment_admin', 403, false, false],
            'server_payment_viewer' => ['server_payment_viewer', 403, false, false],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function paymentAccessProvider(): array
    {
        return [
            'user' => ['user', false, false],
            'admin' => ['admin', false, false],
            'user_manager' => ['user_manager', false, false],
            'super_admin' => ['super_admin', true, true],
            'server_payment_admin' => ['server_payment_admin', true, true],
            'server_payment_viewer' => ['server_payment_viewer', true, false],
        ];
    }

    #[DataProvider('dashboardProvider')]
    public function test_dashboard_boxes_visibility(string $role, bool $seesStats, bool $seesPayment): void
    {
        $this->makePayment();

        $response = $this->actingAs($this->userWithRole($role))->get(route('dashboard'));

        $response->assertOk();
        $seesStats ? $response->assertSee(self::STATS_MARKER) : $response->assertDontSee(self::STATS_MARKER);
        $seesPayment
            ? $response->assertSee(self::DASHBOARD_PAYMENT_MARKER)
            : $response->assertDontSee(self::DASHBOARD_PAYMENT_MARKER);
    }

    #[DataProvider('systemSettingsProvider')]
    public function test_system_settings_boxes_visibility(string $role, int $status, bool $seesStats, bool $seesPayment): void
    {
        $this->makePayment();

        $response = $this->actingAs($this->userWithRole($role))->get(route('backend.system-settings.index'));

        $response->assertStatus($status);

        if ($status !== 200) {
            return;
        }

        $seesStats ? $response->assertSee(self::STATS_MARKER) : $response->assertDontSee(self::STATS_MARKER);
        $seesPayment
            ? $response->assertSee(self::SETTINGS_PAYMENT_MARKER)
            : $response->assertDontSee(self::SETTINGS_PAYMENT_MARKER);
    }

    public function test_guest_is_redirected_to_login_from_dashboard_and_system_settings(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('backend.system-settings.index'))->assertRedirect(route('login'));
    }

    #[DataProvider('paymentAccessProvider')]
    public function test_server_payments_list_access(string $role, bool $canList, bool $canManage): void
    {
        $response = $this->actingAs($this->userWithRole($role))->get(route('backend.server-payments.index'));

        $canList ? $response->assertOk() : $response->assertForbidden();
    }

    public function test_guest_is_redirected_to_login_from_server_payments_routes(): void
    {
        $payment = $this->makePayment();

        $this->get(route('backend.server-payments.index'))->assertRedirect(route('login'));
        $this->get(route('backend.server-payments.create'))->assertRedirect(route('login'));
        $this->post(route('backend.server-payments.store'), $this->payload())->assertRedirect(route('login'));
        $this->get(route('backend.server-payments.edit', $payment))->assertRedirect(route('login'));
        $this->put(route('backend.server-payments.update', $payment), $this->payload())->assertRedirect(route('login'));
        $this->delete(route('backend.server-payments.destroy', $payment))->assertRedirect(route('login'));

        $this->assertSame(1, ServerPayment::count());
        $this->assertSame('paid', $payment->fresh()->status);
    }

    #[DataProvider('paymentAccessProvider')]
    public function test_server_payments_create_and_edit_pages(string $role, bool $canList, bool $canManage): void
    {
        $payment = $this->makePayment();
        $user = $this->userWithRole($role);

        $create = $this->actingAs($user)->get(route('backend.server-payments.create'));
        $edit = $this->actingAs($user)->get(route('backend.server-payments.edit', $payment));

        if ($canManage) {
            $create->assertOk();
            $edit->assertOk();
        } else {
            $create->assertForbidden();
            $edit->assertForbidden();
        }
    }

    #[DataProvider('paymentAccessProvider')]
    public function test_server_payments_store(string $role, bool $canList, bool $canManage): void
    {
        $response = $this->actingAs($this->userWithRole($role))
            ->post(route('backend.server-payments.store'), $this->payload(['variable_symbol' => 'VS-STORE']));

        if ($canManage) {
            $response->assertRedirect(route('backend.server-payments.index'));
            $this->assertDatabaseHas('server_payment_main', ['variable_symbol' => 'VS-STORE']);
        } else {
            $response->assertForbidden();
            $this->assertDatabaseCount('server_payment_main', 0);
        }
    }

    #[DataProvider('paymentAccessProvider')]
    public function test_server_payments_update(string $role, bool $canList, bool $canManage): void
    {
        $payment = $this->makePayment();

        $response = $this->actingAs($this->userWithRole($role))
            ->put(route('backend.server-payments.update', $payment), $this->payload(['status' => 'pending']));

        if ($canManage) {
            $response->assertRedirect(route('backend.server-payments.index'));
            $this->assertSame('pending', $payment->fresh()->status);
        } else {
            $response->assertForbidden();
            $this->assertSame('paid', $payment->fresh()->status);
        }
    }

    #[DataProvider('paymentAccessProvider')]
    public function test_server_payments_destroy(string $role, bool $canList, bool $canManage): void
    {
        $payment = $this->makePayment();

        $response = $this->actingAs($this->userWithRole($role))
            ->delete(route('backend.server-payments.destroy', $payment));

        if ($canManage) {
            $response->assertRedirect(route('backend.server-payments.index'));
            $this->assertDatabaseMissing('server_payment_main', ['id' => $payment->id]);
        } else {
            $response->assertForbidden();
            $this->assertDatabaseHas('server_payment_main', ['id' => $payment->id]);
        }
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'period_start_date' => now()->subDays(10)->format('Y-m-d'),
            'period_end_date' => now()->addDays(20)->format('Y-m-d'),
            'status' => 'paid',
            'amount_without_vat' => '100.00',
            'variable_symbol' => 'VS-1',
        ], $overrides);
    }

    private function makePayment(): ServerPayment
    {
        return ServerPayment::create($this->payload());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home', absolute: false));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_inactive_users_can_not_authenticate(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => LoginRequest::INACTIVE_ACCOUNT_MESSAGE]);
    }

    public function test_inactive_status_is_not_revealed_for_a_wrong_password(): void
    {
        $user = User::factory()->inactive()->create();

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors(['email' => trans('auth.failed')]);
    }

    public function test_users_can_logout(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/logout');

        $this->assertGuest();
        $response->assertRedirect('/');
    }

    public function test_login_is_refused_after_five_failed_attempts_even_with_the_correct_password(): void
    {
        $user = User::factory()->create();

        $this->failLoginTimes($user->email, 5);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertGuest();
        $response->assertSessionHasErrors('email');
        $this->assertNotSame(
            trans('auth.failed'),
            session('errors')->first('email'),
        );
    }

    public function test_login_still_succeeds_with_the_correct_password_after_four_failed_attempts(): void
    {
        $user = User::factory()->create();

        $this->failLoginTimes($user->email, 4);

        $response = $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home', absolute: false));
    }

    public function test_throttling_is_keyed_by_email_so_another_email_from_the_same_ip_is_not_blocked(): void
    {
        $blockedUser = User::factory()->create();
        $otherUser = User::factory()->create();

        $this->failLoginTimes($blockedUser->email, 5);

        $response = $this->post('/login', [
            'email' => $otherUser->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($otherUser);
        $response->assertRedirect(route('home', absolute: false));
    }

    private function failLoginTimes(string $email, int $times): void
    {
        for ($attempt = 0; $attempt < $times; $attempt++) {
            $this->post('/login', [
                'email' => $email,
                'password' => 'wrong-password',
            ]);
        }

        $this->assertGuest();
    }
}

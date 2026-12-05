<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Susdat\Substance;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_token_is_flashed_once_and_only_its_hash_is_stored(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->from(route('apiresources.index'))
            ->post(route('apiresources.store'));

        $response->assertRedirect(route('apiresources.index'));
        $response->assertSessionHas('new_api_token');

        $plainTextToken = session('new_api_token');
        [, $secret] = explode('|', $plainTextToken, 2);

        $stored = PersonalAccessToken::query()->where('tokenable_id', $user->id)->sole();
        $this->assertSame(hash('sha256', $secret), $stored->token);
        $this->assertStringNotContainsString($secret, json_encode($stored->getAttributes()));
    }

    public function test_new_token_expires_after_twelve_months(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('apiresources.store'));

        $stored = PersonalAccessToken::query()->where('tokenable_id', $user->id)->sole();
        $this->assertTrue($stored->expires_at->equalTo(now()->addMonths(12)));
    }

    public function test_expired_token_is_rejected_by_the_api(): void
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('old', ['*'], now()->subDay())->plainTextToken;

        $this->withToken($plainTextToken)->getJson('/api/v1/empodat/substance/NS00000001')->assertUnauthorized();
    }

    public function test_page_shows_the_new_token_once(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->withSession(['new_api_token' => '1|example-secret'])
            ->get(route('apiresources.index'));

        $response->assertOk();
        $response->assertSee('1|example-secret');
    }

    public function test_page_does_not_show_existing_tokens(): void
    {
        $user = User::factory()->create();
        $plainTextToken = $user->createToken('existing')->plainTextToken;

        $response = $this->actingAs($user)->get(route('apiresources.index'));

        $response->assertOk();
        $response->assertSee('existing');
        $response->assertDontSee($plainTextToken);
    }

    public function test_valid_token_of_active_verified_user_can_search_empodat_by_substance(): void
    {
        $user = User::factory()->create();
        Substance::factory()->create(['code' => '12345678']);
        $plainTextToken = $user->createToken('valid', ['*'], now()->addDay())->plainTextToken;

        $this->withToken($plainTextToken)
            ->getJson('/api/v1/empodat/substance/NS12345678')
            ->assertOk()
            ->assertJsonStructure(['data', 'links', 'meta'])
            ->assertJsonCount(0, 'data');
    }

    public function test_user_can_delete_their_own_token(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mine')->accessToken;

        $this->actingAs($user)
            ->delete(route('apiresources.destroy'), ['token_id' => $token->id])
            ->assertRedirect(route('apiresources.index'));

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_user_cannot_delete_another_users_token(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $token = $other->createToken('theirs')->accessToken;

        $this->actingAs($user)
            ->delete(route('apiresources.destroy'), ['token_id' => $token->id])
            ->assertRedirect(route('apiresources.index'));

        $this->assertDatabaseHas('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_guest_is_redirected_to_login_from_the_token_page(): void
    {
        $this->get(route('apiresources.index'))->assertRedirect(route('login'));
    }
}

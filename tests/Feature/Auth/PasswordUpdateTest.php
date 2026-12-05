<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    private const VALID_PASSWORD = 'New-Password-2026';

    /** @var list<string> */
    private array $breachedPasswords = [];

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'api.pwnedpasswords.com/*' => function (Request $request) {
                $lines = [];

                foreach ($this->breachedPasswords as $password) {
                    $hash = strtoupper(sha1($password));

                    if (str_ends_with($request->url(), substr($hash, 0, 5))) {
                        $lines[] = substr($hash, 5).':12345';
                    }
                }

                return Http::response(implode("\n", $lines), 200);
            },
        ]);
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        $response = $this->submit($user, self::VALID_PASSWORD, self::VALID_PASSWORD);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check(self::VALID_PASSWORD, $user->refresh()->password));
    }

    public function test_correct_password_must_be_provided_to_update_password(): void
    {
        $user = User::factory()->create();

        $response = $this->submit($user, self::VALID_PASSWORD, self::VALID_PASSWORD, 'wrong-password');

        $response
            ->assertSessionHasErrorsIn('updatePassword', 'current_password')
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }

    public function test_password_shorter_than_12_characters_is_refused(): void
    {
        $this->assertRefused('Abcdefgh-12');
    }

    public function test_password_without_upper_case_letter_is_refused(): void
    {
        $this->assertRefused('new-password-2026');
    }

    public function test_password_without_lower_case_letter_is_refused(): void
    {
        $this->assertRefused('NEW-PASSWORD-2026');
    }

    public function test_password_without_number_is_refused(): void
    {
        $this->assertRefused('New-Password-Long');
    }

    public function test_password_confirmation_mismatch_is_refused(): void
    {
        $this->assertRefused(self::VALID_PASSWORD, 'Other-Password-2026');
    }

    public function test_password_found_in_known_data_breaches_is_refused(): void
    {
        $this->breachedPasswords = [self::VALID_PASSWORD];

        $this->assertRefused(self::VALID_PASSWORD);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'api.pwnedpasswords.com/range/'));
    }

    private function submit(User $user, string $password, string $confirmation, string $current = 'password'): \Illuminate\Testing\TestResponse
    {
        return $this
            ->actingAs($user)
            ->from('/profile')
            ->put('/password', [
                'current_password' => $current,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ]);
    }

    private function assertRefused(string $password, ?string $confirmation = null): void
    {
        $user = User::factory()->create();

        $this->submit($user, $password, $confirmation ?? $password)
            ->assertSessionHasErrorsIn('updatePassword', 'password')
            ->assertRedirect('/profile');

        $this->assertTrue(Hash::check('password', $user->refresh()->password));
    }
}

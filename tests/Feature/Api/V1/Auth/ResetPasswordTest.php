<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ResetPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_reset_link_updates_password_consumes_token_and_revokes_all_access(): void
    {
        Event::fake([PasswordReset::class]);
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $rememberToken = $user->getRememberToken();
        $currentToken = $user->createToken('current-device')->plainTextToken;
        $otherToken = $user->createToken('other-device')->plainTextToken;
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $resetToken))
            ->assertOk()
            ->assertExactJson([
                'message' => 'Password has been reset successfully. Please sign in again.',
            ]);

        $user->refresh();
        $this->assertTrue(Hash::check('new-password-123', $user->getAuthPassword()));
        $this->assertNotSame($rememberToken, $user->getRememberToken());
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        Event::assertDispatched(
            PasswordReset::class,
            fn (PasswordReset $event): bool => $event->user->getAuthIdentifier() === $user->getAuthIdentifier()
        );

        Auth::forgetGuards();
        $this->withToken($currentToken)->getJson('/api/v1/me')->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/v1/me')->assertUnauthorized();

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'new-password-123',
        ])->assertOk();
    }

    public function test_reset_link_can_be_used_only_once(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $resetToken))
            ->assertOk();

        $this->postJson('/api/v1/reset-password', [
            ...$this->validPayload($user->email, $resetToken),
            'password' => 'second-password-456',
            'password_confirmation' => 'second-password-456',
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.token.0',
                'This password reset link is invalid or has expired.'
            );

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_link_issued_again_invalidates_the_previous_link(): void
    {
        $user = User::factory()->create(['email' => 'verified@example.test']);
        $firstToken = Password::createToken($user);

        $this->travel(61)->seconds();
        $secondToken = Password::createToken($user);

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $firstToken))
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.token.0',
                'This password reset link is invalid or has expired.'
            );

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $secondToken))
            ->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->getAuthPassword()));
    }

    public function test_expired_reset_link_is_rejected_without_changing_password_or_access_tokens(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $accessToken = $user->createToken('current-device')->plainTextToken;
        $resetToken = Password::createToken($user);

        $this->travel(61)->minutes();

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $resetToken))
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.token.0',
                'This password reset link is invalid or has expired.'
            );

        $this->assertTrue(Hash::check('current-password', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);

        Auth::forgetGuards();
        $this->withToken($accessToken)->getJson('/api/v1/me')->assertOk();
    }

    public function test_unverified_email_cannot_use_an_existing_reset_link(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $resetToken = Password::createToken($user);
        $user->forceFill(['email_verified_at' => null])->save();

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $resetToken))
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.token.0',
                'This password reset link is invalid or has expired.'
            );

        $this->assertTrue(Hash::check('current-password', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_unknown_email_and_invalid_token_receive_the_same_reset_error(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $resetToken = Password::createToken($user);
        $payload = $this->validPayload($user->email, $resetToken);

        $invalidTokenResponse = $this->postJson('/api/v1/reset-password', [
            ...$payload,
            'token' => 'invalid-token',
        ]);
        $invalidTokenResponse
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'PASSWORD_RESET_LINK_INVALID')
            ->assertJsonPath(
                'errors.0.details.fields.token.0',
                'This password reset link is invalid or has expired.'
            );

        $this->postJson('/api/v1/reset-password', [
            ...$payload,
            'email' => 'unknown@example.test',
        ])
            ->assertUnprocessable()
            ->assertExactJson($invalidTokenResponse->json());

        $this->assertTrue(Hash::check('current-password', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public static function invalidResetPayloads(): array
    {
        return [
            'missing email' => [
                ['email' => null],
                'email',
                'The email field is required.',
            ],
            'invalid email' => [
                ['email' => 'not-an-email'],
                'email',
                'The email field must be a valid email address.',
            ],
            'missing token' => [
                ['token' => null],
                'token',
                'The token field is required.',
            ],
            'token is not a string' => [
                ['token' => ['invalid']],
                'token',
                'The token field must be a string.',
            ],
            'missing password' => [
                ['password' => null],
                'password',
                'The password field is required.',
            ],
            'short password' => [
                ['password' => 'short', 'password_confirmation' => 'short'],
                'password',
                'The password field must be at least 8 characters.',
            ],
            'password exceeds maximum length' => [
                ['password' => str_repeat('a', 256), 'password_confirmation' => str_repeat('a', 256)],
                'password',
                'The password field must not be greater than 255 characters.',
            ],
            'password confirmation mismatch' => [
                ['password_confirmation' => 'different-password'],
                'password',
                'The password field confirmation does not match.',
            ],
            'missing password confirmation' => [
                ['password_confirmation' => null],
                'password_confirmation',
                'The password confirmation field is required.',
            ],
            'password is not a string' => [
                ['password' => ['new-password'], 'password_confirmation' => ['new-password']],
                'password',
                'The password field must be a string.',
            ],
        ];
    }

    #[DataProvider('invalidResetPayloads')]
    public function test_invalid_reset_payload_is_rejected_without_changing_account_or_token(
        array $overrides,
        string $field,
        string $message
    ): void {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $resetToken = Password::createToken($user);
        $payload = array_replace($this->validPayload($user->email, $resetToken), $overrides);

        $this->postJson('/api/v1/reset-password', $payload)
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertTrue(Hash::check('current-password', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_reset_password_route_returns_429_after_five_requests(): void
    {
        $user = User::factory()->create([
            'email' => 'verified@example.test',
            'password' => 'current-password',
        ]);
        $resetToken = Password::createToken($user);
        $payload = [
            ...$this->validPayload($user->email, $resetToken),
            'token' => 'invalid-token',
        ];

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/reset-password', $payload)
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/reset-password', $payload)
            ->assertTooManyRequests();

        $this->assertTrue(Hash::check('current-password', $user->fresh()->getAuthPassword()));
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    }

    public function test_reset_password_route_is_public(): void
    {
        $user = User::factory()->create(['email' => 'verified@example.test']);
        $resetToken = Password::createToken($user);

        $this->postJson('/api/v1/reset-password', $this->validPayload($user->email, $resetToken))
            ->assertOk();

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->getAuthPassword()));
    }

    private function validPayload(string $email, string $token): array
    {
        return [
            'email' => $email,
            'token' => $token,
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ];
    }
}

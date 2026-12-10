<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_change_password_requires_authentication(): void
    {
        $this->putJson('/api/v1/me/password', $this->validPayload())
            ->assertUnauthorized();

        $this->withToken('invalid-token')
            ->putJson('/api/v1/me/password', $this->validPayload())
            ->assertUnauthorized();
    }

    public function test_user_can_change_password_and_all_access_tokens_are_revoked(): void
    {
        $user = User::factory()->create(['password' => 'current-password']);
        $currentToken = $user->createToken('current-device')->plainTextToken;
        $otherToken = $user->createToken('other-device')->plainTextToken;

        $this->withToken($currentToken)
            ->putJson('/api/v1/me/password', $this->validPayload())
            ->assertOk()
            ->assertJsonPath(
                'message',
                'Password updated successfully. Please sign in again.'
            )
            ->assertJsonMissingPath('data.password');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 0);

        Auth::forgetGuards();
        $this->withToken($currentToken)->getJson('/api/v1/me')->assertUnauthorized();

        Auth::forgetGuards();
        $this->withToken($otherToken)->getJson('/api/v1/me')->assertUnauthorized();

        $this->postJson('/api/v1/login', [
            'email' => $user->email,
            'password' => 'new-password-123',
        ])->assertOk();
    }

    public function test_incorrect_current_password_is_rejected_without_changing_password_or_tokens(): void
    {
        $user = User::factory()->create(['password' => 'current-password']);
        $currentToken = $user->createToken('current-device')->plainTextToken;
        $otherToken = $user->createToken('other-device')->plainTextToken;

        $this->withToken($currentToken)
            ->putJson('/api/v1/me/password', [
                ...$this->validPayload(),
                'current_password' => 'incorrect-password',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'CURRENT_PASSWORD_INVALID')
            ->assertJsonPath(
                'errors.0.details.fields.current_password.0',
                'The current password is incorrect.'
            );

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 2);
        $this->withToken($otherToken)->getJson('/api/v1/me')->assertOk();
    }

    public static function invalidPasswordPayloads(): array
    {
        return [
            'missing current password' => [
                ['current_password' => null],
                'current_password',
                'The current password field is required.',
            ],
            'missing new password' => [
                ['password' => null],
                'password',
                'The password field is required.',
            ],
            'new password too short' => [
                ['password' => 'short', 'password_confirmation' => 'short'],
                'password',
                'The password field must be at least 8 characters.',
            ],
            'new password too long' => [
                ['password' => str_repeat('a', 256), 'password_confirmation' => str_repeat('a', 256)],
                'password',
                'The password field must not be greater than 255 characters.',
            ],
            'new password matches current password' => [
                ['password' => 'current-password', 'password_confirmation' => 'current-password'],
                'password',
                'The password field and current password must be different.',
            ],
            'new password is not a string' => [
                ['password' => ['new-password'], 'password_confirmation' => ['new-password']],
                'password',
                'The password field must be a string.',
            ],
            'confirmation mismatch' => [
                ['password_confirmation' => 'different-password'],
                'password',
                'The password field confirmation does not match.',
            ],
            'missing confirmation' => [
                ['password_confirmation' => null],
                'password_confirmation',
                'The password confirmation field is required.',
            ],
        ];
    }

    #[DataProvider('invalidPasswordPayloads')]
    public function test_invalid_password_payload_is_rejected_without_changing_password_or_tokens(
        array $overrides,
        string $field,
        string $message
    ): void {
        $user = User::factory()->create(['password' => 'current-password']);
        $token = $user->createToken('current-device')->plainTextToken;

        $this->withToken($token)
            ->putJson('/api/v1/me/password', array_replace($this->validPayload(), $overrides))
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($token)->getJson('/api/v1/me')->assertOk();
    }

    public function test_password_change_rate_limit_returns_429_after_five_requests(): void
    {
        $user = User::factory()->create(['password' => 'current-password']);
        $token = $user->createToken('rate-limited-device')->plainTextToken;

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withToken($token)
                ->putJson('/api/v1/me/password', [
                    ...$this->validPayload(),
                    'current_password' => 'incorrect-password',
                ])
                ->assertUnprocessable();
        }

        $this->withToken($token)
            ->putJson('/api/v1/me/password', [
                ...$this->validPayload(),
                'current_password' => 'incorrect-password',
            ])
            ->assertTooManyRequests();

        $this->assertTrue(Hash::check('current-password', $user->fresh()->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    private function validPayload(): array
    {
        return [
            'current_password' => 'current-password',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ];
    }
}

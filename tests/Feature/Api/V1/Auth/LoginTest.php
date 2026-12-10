<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_user_can_login_and_use_the_returned_token(): void
    {
        User::factory()->create([
            'email' => 'customer@example.test',
            'password' => 'password-123',
        ]);

        $response = $this->postJson('/api/v1/login', [
            'email' => 'customer@example.test',
            'password' => 'password-123',
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('data.user.email', 'customer@example.test')
            ->assertJsonStructure(['data' => ['token']]);

        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($response->json('data.token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'customer@example.test');
    }

    public static function invalidLoginPayloads(): array
    {
        return [
            'missing email' => [['email' => null], 'email', 'The email field is required.'],
            'invalid email' => [['email' => 'not-an-email'], 'email', 'The email field must be a valid email address.'],
            'missing password' => [['password' => null], 'password', 'The password field is required.'],
        ];
    }

    #[DataProvider('invalidLoginPayloads')]
    public function test_login_rejects_invalid_fields_with_the_expected_message(
        array $overrides,
        string $field,
        string $message
    ): void {
        $this->postJson('/api/v1/login', array_replace($this->validPayload(), $overrides))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'VALIDATION_FAILED')
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_rejects_unknown_email_and_wrong_password_with_the_same_message(): void
    {
        User::factory()->create(['email' => 'customer@example.test']);

        foreach ([
            ['email' => 'unknown@example.test', 'password' => 'password-123'],
            ['email' => 'customer@example.test', 'password' => 'wrong-password'],
        ] as $credentials) {
            $this->postJson('/api/v1/login', $credentials)
                ->assertUnauthorized()
                ->assertJsonPath('errors.0.code', 'INVALID_CREDENTIALS')
                ->assertJsonPath('errors.0.message', 'The provided credentials are incorrect.')
                ->assertJsonPath('errors.0.details.fields.email.0', 'The provided credentials are incorrect.');
        }

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_suspended_user_cannot_login(): void
    {
        User::factory()->create([
            'email' => 'suspended@example.test',
            'password' => 'password-123',
            'status' => UserStatus::SUSPENDED,
        ]);

        $this->postJson('/api/v1/login', [
            'email' => 'suspended@example.test',
            'password' => 'password-123',
        ])
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'ACCOUNT_INACTIVE')
            ->assertJsonPath('errors.0.message', 'Your account is not active.')
            ->assertJsonPath('errors.0.details.fields.email.0', 'Your account is not active.');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function validPayload(): array
    {
        return [
            'email' => 'customer@example.test',
            'password' => 'password-123',
        ];
    }
}

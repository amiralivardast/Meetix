<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegisterTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_receives_a_persisted_token(): void
    {
        $response = $this->postJson('/api/v1/register', $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('message', 'Registration successful.')
            ->assertJsonPath('data.user.name', 'Test Customer')
            ->assertJsonPath('data.user.email', 'customer@example.test')
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonPath('data.user.status', 'active')
            ->assertJsonStructure(['data' => ['token']]);

        $user = User::where('email', 'customer@example.test')->firstOrFail();
        $this->assertSame(UserRole::CUSTOMER, $user->role);
        $this->assertSame(UserStatus::ACTIVE, $user->status);
        $this->assertTrue(Hash::check('password-123', $user->password));
        $this->assertDatabaseCount('personal_access_tokens', 1);
        $this->withToken($response->json('data.token'))
            ->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'customer@example.test');
    }

    public static function invalidRegistrationPayloads(): array
    {
        return [
            'missing name' => [['name' => null], 'name', 'The name field is required.'],
            'short name' => [['name' => 'A'], 'name', 'The name field must be at least 2 characters.'],
            'long name' => [['name' => str_repeat('a', 256)], 'name', 'The name field must not be greater than 255 characters.'],
            'missing email' => [['email' => null], 'email', 'The email field is required.'],
            'invalid email' => [['email' => 'not-an-email'], 'email', 'The email field must be a valid email address.'],
            'email exceeding supported length' => [['email' => str_repeat('a', 250).'@test.com'], 'email', 'The email field must be a valid email address.'],
            'reserved accounts invalid domain' => [['email' => 'new-user@accounts.invalid'], 'email', 'The email domain .invalid is reserved.'],
            'reserved mixed-case invalid domain' => [['email' => 'new-user@subdomain.INVALID'], 'email', 'The email domain .invalid is reserved.'],
            'missing password' => [['password' => null], 'password', 'The password field is required.'],
            'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password', 'The password field must be at least 8 characters.'],
            'password confirmation mismatch' => [['password_confirmation' => 'different'], 'password', 'The password field confirmation does not match.'],
        ];
    }

    #[DataProvider('invalidRegistrationPayloads')]
    public function test_registration_rejects_invalid_fields_with_the_expected_message(
        array $overrides,
        string $field,
        string $message
    ): void {
        $this->postJson('/api/v1/register', array_replace($this->validPayload(), $overrides))
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registration_rejects_an_email_that_is_already_in_use(): void
    {
        User::factory()->create(['email' => 'customer@example.test']);

        $this->postJson('/api/v1/register', $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.email.0', 'The email has already been taken.');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_registration_rejects_an_email_reserved_by_a_pending_change(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['pending_email' => 'customer@example.test'])->save();

        $this->postJson('/api/v1/register', $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.email.0', 'The email has already been taken.');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    private function validPayload(): array
    {
        return [
            'name' => 'Test Customer',
            'email' => 'customer@example.test',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
        ];
    }
}

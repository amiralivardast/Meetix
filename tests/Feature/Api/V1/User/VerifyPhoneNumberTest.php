<?php

namespace Tests\Feature\Api\V1\User;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VerifyPhoneNumberTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_verification_requires_authentication(): void
    {
        $this->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertUnauthorized();
    }

    public function test_correct_unexpired_code_verifies_the_current_phone_number(): void
    {
        $user = User::factory()->create(['phone' => '09123456789']);
        $verificationCode = $user->phoneVerificationCodes()->create([
            'phone' => '09123456789',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $token = $user->createToken('verify-phone')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertOk()
            ->assertJsonPath('message', 'Phone number verified successfully.');

        $user->refresh();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotNull($verificationCode->fresh()->verified_at);
    }

    public function test_wrong_code_increments_attempt_count_without_verifying_the_phone(): void
    {
        $user = User::factory()->create(['phone' => '09123456789']);
        $verificationCode = $user->phoneVerificationCodes()->create([
            'phone' => '09123456789',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $token = $user->createToken('wrong-phone-code')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => '654321'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'PHONE_VERIFICATION_CODE_INVALID')
            ->assertApiValidationErrors('code');

        $this->assertSame(1, $verificationCode->fresh()->attempts);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_expired_code_is_rejected_without_changing_verification_state(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->create(['phone' => '09123456789']);
        $verificationCode = $user->phoneVerificationCodes()->create([
            'phone' => '09123456789',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->subSecond(),
        ]);
        $token = $user->createToken('expired-phone-code')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('code');

        $this->assertSame(0, $verificationCode->fresh()->attempts);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_code_at_attempt_limit_is_rejected(): void
    {
        $user = User::factory()->create(['phone' => '09123456789']);
        $verificationCode = $user->phoneVerificationCodes()->create([
            'phone' => '09123456789',
            'code_hash' => Hash::make('123456'),
            'attempts' => 5,
            'expires_at' => now()->addMinutes(10),
        ]);
        $token = $user->createToken('locked-phone-code')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('code');

        $this->assertSame(5, $verificationCode->fresh()->attempts);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_code_for_previous_phone_number_cannot_verify_the_new_number(): void
    {
        $user = User::factory()->create(['phone' => '09222222222']);
        $user->phoneVerificationCodes()->create([
            'phone' => '09111111111',
            'code_hash' => Hash::make('123456'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $token = $user->createToken('stale-phone-code')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => '123456'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('code');

        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public static function invalidVerificationCodes(): array
    {
        return [
            'too short' => ['12345'],
            'too long' => ['1234567'],
            'letters' => ['12a456'],
            'Arabic digits' => ['۱۲۳۴۵۶'],
        ];
    }

    #[DataProvider('invalidVerificationCodes')]
    public function test_code_with_invalid_format_is_rejected(string $code): void
    {
        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('invalid-phone-code-format')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification/verify', ['code' => $code])
            ->assertUnprocessable()
            ->assertApiValidationErrors('code');

        $this->assertDatabaseCount('phone_verification_codes', 0);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_phone_verification_request_requires_a_phone_number(): void
    {
        $user = User::factory()->create(['phone' => null]);
        $token = $user->createToken('missing-phone')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'PHONE_REQUIRED')
            ->assertApiValidationErrors('phone');

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_already_verified_phone_cannot_request_another_code(): void
    {
        $user = User::factory()->create([
            'phone' => '09123456789',
            'phone_verified_at' => now(),
        ]);
        $token = $user->createToken('already-verified-phone')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'PHONE_ALREADY_VERIFIED')
            ->assertApiValidationErrors('phone');

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_requesting_a_new_code_replaces_the_previous_active_code(): void
    {
        Http::preventStrayRequests();
        config()->set('services.sms_ir.api_key', null);
        config()->set('services.sms_ir.template_id', null);
        $user = User::factory()->create(['phone' => '09123456789']);
        $oldCode = $user->phoneVerificationCodes()->create([
            'phone' => '09123456789',
            'code_hash' => Hash::make('111111'),
            'expires_at' => now()->addMinutes(10),
        ]);
        $token = $user->createToken('replace-phone-code')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertAccepted();

        $this->assertDatabaseMissing('phone_verification_codes', ['id' => $oldCode->id]);
        $this->assertSame(1, $user->phoneVerificationCodes()->count());
        $this->assertIsString($response->json('verification_code'));
    }

    public function test_production_without_sms_configuration_returns_503_without_creating_a_code(): void
    {
        $this->app->instance('env', 'production');
        config()->set('services.sms_ir.api_key', null);
        config()->set('services.sms_ir.template_id', null);

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('production-without-sms')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_sms_api_key_without_template_configuration_returns_503_without_sending(): void
    {
        Http::preventStrayRequests();
        config()->set('services.sms_ir.api_key', 'test-api-key');
        config()->set('services.sms_ir.template_id', null);

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('missing-sms-template')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_phone_verification_requests_are_rate_limited_after_three_requests(): void
    {
        Http::preventStrayRequests();
        config()->set('services.sms_ir.api_key', null);
        config()->set('services.sms_ir.template_id', null);
        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('rate-limited-phone-verification')->plainTextToken;

        $this->withToken($token)->postJson('/api/v1/me/phone-verification')->assertAccepted();
        $this->withToken($token)->postJson('/api/v1/me/phone-verification')->assertAccepted();
        $this->withToken($token)->postJson('/api/v1/me/phone-verification')->assertAccepted();
        $this->withToken($token)->postJson('/api/v1/me/phone-verification')->assertTooManyRequests();

        $this->assertSame(1, $user->phoneVerificationCodes()->count());
    }
}

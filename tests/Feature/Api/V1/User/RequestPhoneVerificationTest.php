<?php

namespace Tests\Feature\Api\V1\User;

use App\Models\PhoneVerificationCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestPhoneVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_verification_request_requires_authentication(): void
    {
        $this->postJson('/api/v1/me/phone-verification')
            ->assertUnauthorized();
    }

    public function test_phone_verification_uses_sms_ir_and_does_not_return_the_code(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sms.ir/v1/send/verify' => Http::response(['status' => 1]),
        ]);
        config()->set('services.sms_ir.api_key', 'test-api-key');
        config()->set('services.sms_ir.template_id', '123456');

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('phone-verification')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertAccepted()
            ->assertJsonPath('message', 'Phone verification code sent.')
            ->assertJsonMissingPath('verification_code');

        $sentCode = null;
        Http::assertSent(function (Request $request) use (&$sentCode): bool {
            $sentCode = $request['parameters'][0]['value'];

            return $request->url() === 'https://api.sms.ir/v1/send/verify'
                && $request->hasHeader('X-API-KEY', 'test-api-key')
                && $request['mobile'] === '09123456789'
                && $request['templateId'] === 123456
                && $request['parameters'][0]['name'] === 'Code';
        });

        $verificationCode = PhoneVerificationCode::query()->firstOrFail();
        $this->assertSame('09123456789', $verificationCode->phone);
        $this->assertIsString($sentCode);
        $this->assertTrue(Hash::check($sentCode, $verificationCode->code_hash));
    }

    public function test_sms_ir_failure_does_not_leave_an_active_verification_code(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sms.ir/v1/send/verify' => Http::response(['status' => 0]),
        ]);
        config()->set('services.sms_ir.api_key', 'test-api-key');

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('phone-verification-failure')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_sms_ir_http_error_does_not_leave_an_active_verification_code(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sms.ir/v1/send/verify' => Http::response(['message' => 'Unavailable'], 500),
        ]);
        config()->set('services.sms_ir.api_key', 'test-api-key');

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('phone-verification-http-error')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_sms_ir_connection_failure_does_not_leave_an_active_verification_code(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sms.ir/v1/send/verify' => Http::failedConnection(),
        ]);
        config()->set('services.sms_ir.api_key', 'test-api-key');

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('phone-verification-connection-failure')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertServiceUnavailable();

        $this->assertDatabaseCount('phone_verification_codes', 0);
    }

    public function test_testing_request_returns_the_code_when_sms_ir_is_not_configured(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'api.sms.ir/v1/send/verify' => Http::response(['status' => 1]),
        ]);
        config()->set('services.sms_ir.api_key', null);

        $user = User::factory()->create(['phone' => '09123456789']);
        $token = $user->createToken('phone-verification-development')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/api/v1/me/phone-verification')
            ->assertAccepted()
            ->assertJsonPath(
                'message',
                'Use the development verification code to verify this phone number.'
            );

        Http::assertNothingSent();
        $code = $response->json('verification_code');
        $this->assertIsString($code);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(1, PhoneVerificationCode::query()->where('user_id', $user->id)->count());
    }
}

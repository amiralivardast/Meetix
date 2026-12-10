<?php

namespace Tests\Feature\Api\V1\User;

use App\Models\User;
use App\Notifications\VerifyPendingEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class UserVerificationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_signed_email_link_verifies_the_user_and_dispatches_event(): void
    {
        $user = User::factory()->unverified()->create();
        Event::fake([Verified::class]);
        $url = URL::temporarySignedRoute(
            'api.v1.verification.verify',
            now()->addMinutes(10),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('message', 'Email address verified successfully.');

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
    }

    public function test_email_link_with_invalid_hash_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute(
            'api.v1.verification.verify',
            now()->addMinutes(10),
            [
                'id' => $user->getKey(),
                'hash' => sha1('someone-elses-email@example.test'),
            ]
        );

        $this->getJson($url)
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EMAIL_VERIFICATION_LINK_INVALID')
            ->assertJsonPath('errors.0.message', 'This email verification link is invalid.');

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_requesting_an_email_change_keeps_the_old_address_primary_and_verifiable(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create([
            'email' => 'old-address@example.test',
        ]);
        $oldEmailUrl = URL::temporarySignedRoute(
            'api.v1.verification.verify',
            now()->addMinutes(10),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );
        $token = $user->createToken('change-email-before-verification')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', ['email' => 'new-address@example.test'])
            ->assertAccepted()
            ->assertJsonPath('data.email', 'old-address@example.test')
            ->assertJsonPath('data.pending_email', 'new-address@example.test');

        $this->getJson($oldEmailUrl)
            ->assertOk()
            ->assertJsonPath('message', 'Email address verified successfully.');

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame('old-address@example.test', $user->email);
        $this->assertSame('new-address@example.test', $user->pending_email);
        Notification::assertSentOnDemand(VerifyPendingEmail::class);
    }

    public function test_expired_email_link_is_rejected(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->unverified()->create();
        $url = URL::temporarySignedRoute(
            'api.v1.verification.verify',
            now()->subSecond(),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $this->getJson($url)->assertUnprocessable();

        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_verifying_an_already_verified_email_is_idempotent(): void
    {
        $user = User::factory()->create();
        $verifiedAt = $user->email_verified_at;
        Event::fake([Verified::class]);
        $url = URL::temporarySignedRoute(
            'api.v1.verification.verify',
            now()->addMinutes(10),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        $this->getJson($url)
            ->assertOk()
            ->assertJsonPath('message', 'Email address verified successfully.');

        $this->assertSame(
            $verifiedAt->toISOString(),
            $user->fresh()->email_verified_at->toISOString()
        );
        Event::assertNotDispatched(Verified::class);
    }

    public function test_resending_email_verification_requires_authentication(): void
    {
        $this->postJson('/api/v1/email/verification-notification')
            ->assertUnauthorized();
    }

    public function test_unverified_user_can_resend_email_verification_notification(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $token = $user->createToken('resend-email-verification')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/email/verification-notification')
            ->assertAccepted()
            ->assertJsonPath('message', 'Email verification link sent.');

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_verified_user_does_not_receive_a_duplicate_verification_notification(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $token = $user->createToken('already-verified-email')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/email/verification-notification')
            ->assertOk()
            ->assertJsonPath('message', 'Email address is already verified.');

        Notification::assertNothingSent();
    }
}

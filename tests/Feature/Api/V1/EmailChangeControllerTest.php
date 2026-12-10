<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Notifications\EmailChanged;
use App\Notifications\VerifyPendingEmail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailChangeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_when_email_change_request_is_unauthenticated(): void
    {
        $this->postJson('/api/v1/me/email-change', [
            'email' => 'new-address@example.test',
        ])->assertUnauthorized();
    }

    public function test_confirming_new_email_makes_it_primary_and_notifies_the_old_address(): void
    {
        Queue::fake();
        $user = User::factory()->create([
            'email' => 'old-address@example.test',
        ]);
        $oldVerifiedAt = $user->email_verified_at;
        DB::table('password_reset_tokens')->insert([
            [
                'email' => 'old-address@example.test',
                'token' => 'old-reset-token',
                'created_at' => now(),
            ],
            [
                'email' => 'new-address@example.test',
                'token' => 'new-reset-token',
                'created_at' => now(),
            ],
        ]);
        $token = $user->createToken('email-change')->plainTextToken;
        $user->createToken('another-device');

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'new-address@example.test',
            ])
            ->assertAccepted()
            ->assertExactJson([
                'message' => 'A confirmation link has been sent to the new email address.',
                'data' => [
                    'email' => 'old-address@example.test',
                    'pending_email' => 'new-address@example.test',
                ],
            ]);

        $user->refresh();
        $this->assertSame('old-address@example.test', $user->email);
        $this->assertSame('new-address@example.test', $user->pending_email);
        $this->assertSame($oldVerifiedAt->toISOString(), $user->email_verified_at->toISOString());

        $verificationJob = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertInstanceOf(SendQueuedNotifications::class, $verificationJob);
        $this->assertInstanceOf(VerifyPendingEmail::class, $verificationJob->notification);
        $this->assertTrue($verificationJob->shouldBeEncrypted);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $verificationJob->notification);
        $this->assertSame(
            'new-address@example.test',
            $verificationJob->notifiables->first()->routes['mail']
        );

        $verificationUrl = $verificationJob->notification->verificationUrl;

        $this->getJson($verificationUrl)
            ->assertOk()
            ->assertJsonPath('message', 'Email address changed successfully.');

        $user->refresh();
        $this->assertSame('new-address@example.test', $user->email);
        $this->assertNull($user->pending_email);
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseCount('password_reset_tokens', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        Queue::assertPushedTimes(SendQueuedNotifications::class, 2);
        $changeNoticeJob = Queue::pushed(SendQueuedNotifications::class)->last();
        $this->assertInstanceOf(SendQueuedNotifications::class, $changeNoticeJob);
        $this->assertInstanceOf(EmailChanged::class, $changeNoticeJob->notification);
        $this->assertTrue($changeNoticeJob->shouldBeEncrypted);
        $this->assertSame(
            'old-address@example.test',
            $changeNoticeJob->notifiables->first()->routes['mail']
        );
        $this->assertSame('new-address@example.test', $changeNoticeJob->notification->newEmail);
    }

    public function test_returns_email_already_in_use_when_request_uses_an_email_owned_by_another_account(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $existingUser = User::factory()->create([
            'email' => 'existing-address@example.test',
        ]);
        $token = $user->createToken('duplicate-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => $existingUser->email,
            ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EMAIL_ALREADY_IN_USE')
            ->assertJsonPath('errors.0.details.fields.email.0', 'This email address is already in use.');

        $this->assertNull($user->fresh()->pending_email);
        Queue::assertNothingPushed();
    }

    public function test_returns_email_already_in_use_when_request_uses_an_email_reserved_by_another_pending_change(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherUser->forceFill(['pending_email' => 'reserved-address@example.test'])->save();
        $token = $user->createToken('reserved-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'reserved-address@example.test',
            ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EMAIL_ALREADY_IN_USE')
            ->assertJsonPath('errors.0.details.fields.email.0', 'This email address is already in use.');

        $this->assertNull($user->fresh()->pending_email);
        Queue::assertNothingPushed();
    }

    public function test_returns_422_when_request_uses_a_reserved_invalid_email_domain(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $token = $user->createToken('reserved-domain-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'new-address@ACCOUNTS.INVALID',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.email.0', 'The email domain .invalid is reserved.');

        $this->assertNull($user->fresh()->pending_email);
        Queue::assertNothingPushed();
    }

    public function test_same_current_email_returns_conflict_while_malformed_and_missing_emails_return_validation_errors(): void
    {
        Queue::fake();
        $user = User::factory()->create([
            'email' => 'current-address@example.test',
        ]);
        $token = $user->createToken('invalid-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'current-address@example.test',
            ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EMAIL_UNCHANGED')
            ->assertJsonPath('errors.0.details.fields.email.0', 'The new email must be different from your current email.');

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'not-an-email',
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors('email');

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.email.0', 'The email field is required.');

        $this->assertNull($user->fresh()->pending_email);
        Queue::assertNothingPushed();
    }

    public function test_returns_422_when_request_sets_protected_account_attributes(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $token = $user->createToken('protected-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'new-address@example.test',
                'role' => 'admin',
                'status' => 'inactive',
                'email_verified_at' => now()->toISOString(),
                'pending_email' => 'attacker@example.test',
            ])
            ->assertUnprocessable()
            ->assertApiValidationErrors([
                'role',
                'status',
                'email_verified_at',
                'pending_email',
            ]);

        $this->assertNull($user->fresh()->pending_email);
        Queue::assertNothingPushed();
    }

    public function test_returns_429_after_three_email_change_requests_per_minute(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $token = $user->createToken('throttled-email-change')->plainTextToken;
        $firstVerificationUrl = null;

        foreach ([
            'first-address@example.test',
            'second-address@example.test',
            'third-address@example.test',
        ] as $email) {
            $this->withToken($token)
                ->postJson('/api/v1/me/email-change', ['email' => $email])
                ->assertAccepted();

            if ($firstVerificationUrl === null) {
                $job = Queue::pushed(SendQueuedNotifications::class)->first();
                $this->assertInstanceOf(SendQueuedNotifications::class, $job);
                $firstVerificationUrl = $job->notification->verificationUrl;
            }
        }

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'fourth-address@example.test',
            ])
            ->assertTooManyRequests();

        $this->assertSame('third-address@example.test', $user->fresh()->pending_email);
        Queue::assertPushedTimes(SendQueuedNotifications::class, 3);

        $this->getJson($firstVerificationUrl)->assertUnprocessable();
    }

    public function test_returns_403_when_confirmation_hash_does_not_match_pending_email(): void
    {
        $user = User::factory()->create(['email' => 'old-address@example.test']);
        $user->forceFill(['pending_email' => 'new-address@example.test'])->save();
        $url = URL::temporarySignedRoute(
            'api.v1.email-change.verify',
            now()->addMinutes(10),
            [
                'user' => $user->getKey(),
                'hash' => sha1('different-address@example.test'),
            ]
        );

        $this->getJson($url)
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EMAIL_CHANGE_LINK_INVALID')
            ->assertJsonPath('errors.0.message', 'This email change link is invalid or has expired.');

        $this->assertSame('old-address@example.test', $user->fresh()->email);
        $this->assertSame('new-address@example.test', $user->fresh()->pending_email);
    }

    public function test_returns_403_when_confirmation_link_is_expired(): void
    {
        $this->travelTo(now()->startOfSecond());
        $user = User::factory()->create(['email' => 'old-address@example.test']);
        $user->forceFill(['pending_email' => 'new-address@example.test'])->save();
        $url = URL::temporarySignedRoute(
            'api.v1.email-change.verify',
            now()->subSecond(),
            [
                'user' => $user->getKey(),
                'hash' => sha1('new-address@example.test'),
            ]
        );

        $this->getJson($url)->assertUnprocessable();

        $this->assertSame('old-address@example.test', $user->fresh()->email);
        $this->assertSame('new-address@example.test', $user->fresh()->pending_email);
    }

    public function test_returns_403_when_confirmation_url_signature_is_modified(): void
    {
        $user = User::factory()->create(['email' => 'old-address@example.test']);
        $user->forceFill(['pending_email' => 'new-address@example.test'])->save();
        $url = URL::temporarySignedRoute(
            'api.v1.email-change.verify',
            now()->addMinutes(10),
            [
                'user' => $user->getKey(),
                'hash' => sha1('new-address@example.test'),
            ]
        );

        $this->getJson($url.'&tampered=1')->assertUnprocessable();

        $this->assertSame('old-address@example.test', $user->fresh()->email);
        $this->assertSame('new-address@example.test', $user->fresh()->pending_email);
    }

    public function test_returns_422_when_pending_email_is_claimed_before_confirmation(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $token = $user->createToken('late-email-collision')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'new-address@example.test',
            ])
            ->assertAccepted();

        $verificationJob = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertInstanceOf(SendQueuedNotifications::class, $verificationJob);
        User::factory()->create(['email' => 'new-address@example.test']);

        $this->getJson($verificationJob->notification->verificationUrl)
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EMAIL_NO_LONGER_AVAILABLE')
            ->assertJsonPath('errors.0.details.fields.email.0', 'This email address is no longer available.');

        $this->assertNotSame('new-address@example.test', $user->fresh()->email);
        $this->assertSame('new-address@example.test', $user->fresh()->pending_email);
        Queue::assertPushedTimes(SendQueuedNotifications::class, 1);
    }

    public function test_returns_403_when_confirmation_link_is_replayed_after_a_successful_change(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $token = $user->createToken('replayed-email-change')->plainTextToken;

        $this->withToken($token)
            ->postJson('/api/v1/me/email-change', [
                'email' => 'new-address@example.test',
            ])
            ->assertAccepted();

        $verificationJob = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertInstanceOf(SendQueuedNotifications::class, $verificationJob);
        $verificationUrl = $verificationJob->notification->verificationUrl;

        $this->getJson($verificationUrl)->assertOk();
        $this->getJson($verificationUrl)
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EMAIL_CHANGE_LINK_INVALID')
            ->assertJsonPath('errors.0.message', 'This email change link is invalid or has expired.');

        $this->assertSame('new-address@example.test', $user->fresh()->email);
        $this->assertNull($user->fresh()->pending_email);
        Queue::assertPushedTimes(SendQueuedNotifications::class, 2);
    }
}

<?php

namespace Tests\Feature\Api\V1\Auth;

use App\Models\User;
use App\Notifications\QueuedPasswordReset;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RequestPasswordResetLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_request_returns_same_generic_response_for_unknown_unverified_and_verified_emails(): void
    {
        Queue::fake();
        $unverifiedUser = User::factory()->unverified()->create([
            'email' => 'unverified@example.test',
        ]);
        User::factory()->create(['email' => 'verified@example.test']);

        $responses = collect([
            'unknown@example.test',
            $unverifiedUser->email,
            'verified@example.test',
        ])->map(fn (string $email) => $this->postJson('/api/v1/forgot-password', [
            'email' => $email,
        ]));

        foreach ($responses as $response) {
            $response
                ->assertAccepted()
                ->assertExactJson([
                    'message' => 'If the email address is eligible for password reset, instructions will be sent.',
                ]);
        }

        Queue::assertPushedTimes(SendQueuedNotifications::class, 1);
        $this->assertDatabaseCount('password_reset_tokens', 1);
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => 'verified@example.test',
        ]);
    }

    public function test_verified_email_reset_notification_is_encrypted_and_uses_the_frontend_reset_url(): void
    {
        Queue::fake();
        config(['services.frontend_url' => 'https://app.meetix.test/']);
        $user = User::factory()->create([
            'email' => 'verified@example.test',
        ]);

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])
            ->assertAccepted();

        $queuedNotification = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertInstanceOf(SendQueuedNotifications::class, $queuedNotification);
        $this->assertInstanceOf(QueuedPasswordReset::class, $queuedNotification->notification);
        $this->assertTrue($queuedNotification->shouldBeEncrypted);
        $this->assertInstanceOf(ShouldBeEncrypted::class, $queuedNotification->notification);

        $notification = $queuedNotification->notification;

        if (! $notification instanceof QueuedPasswordReset) {
            self::fail('The queued notification is not a password reset notification.');
        }

        $mail = $notification->toMail($user);

        $this->assertSame(
            'https://app.meetix.test/reset-password?token='
                .$notification->token
                .'&email=verified%40example.test',
            $mail->actionUrl
        );
        $this->assertSame(
            'verified@example.test',
            $user->getEmailForPasswordReset()
        );
        $this->assertDatabaseHas('password_reset_tokens', [
            'email' => $user->email,
        ]);
    }

    public function test_request_throttle_returns_same_generic_response_without_queueing_another_email(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'verified@example.test']);

        $this->postJson('/api/v1/forgot-password', ['email' => 'verified@example.test'])
            ->assertAccepted()
            ->assertJsonPath(
                'message',
                'If the email address is eligible for password reset, instructions will be sent.'
            );

        $this->postJson('/api/v1/forgot-password', ['email' => 'verified@example.test'])
            ->assertAccepted()
            ->assertJsonPath(
                'message',
                'If the email address is eligible for password reset, instructions will be sent.'
            );

        Queue::assertPushedTimes(SendQueuedNotifications::class, 1);
        $this->assertDatabaseCount('password_reset_tokens', 1);
    }

    public function test_forgot_password_route_returns_429_after_five_requests(): void
    {
        Queue::fake();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/v1/forgot-password', [
                'email' => 'unknown@example.test',
            ])->assertAccepted();
        }

        $this->postJson('/api/v1/forgot-password', [
            'email' => 'unknown@example.test',
        ])->assertTooManyRequests();

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public static function invalidEmailPayloads(): array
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
            'email exceeds maximum length' => [
                ['email' => str_repeat('a', 250).'@example.test'],
                'email',
                'The email field must be a valid email address.',
            ],
            'email is not a string' => [
                ['email' => ['verified@example.test']],
                'email',
                'The email field must be a valid email address.',
            ],
        ];
    }

    #[DataProvider('invalidEmailPayloads')]
    public function test_forgot_password_rejects_invalid_email_payloads_without_creating_a_token(
        array $overrides,
        string $field,
        string $message
    ): void {
        Queue::fake();

        $this->postJson('/api/v1/forgot-password', $overrides)
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);

        Queue::assertNothingPushed();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_forgot_password_route_is_public(): void
    {
        Queue::fake();
        User::factory()->create(['email' => 'verified@example.test']);

        $this->postJson('/api/v1/forgot-password', ['email' => 'verified@example.test'])
            ->assertAccepted();

        Queue::assertPushedTimes(SendQueuedNotifications::class, 1);
    }
}

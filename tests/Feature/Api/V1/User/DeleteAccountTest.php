<?php

namespace Tests\Feature\Api\V1\User;

use App\Enums\UserRole;
use App\Models\User;
use App\Notifications\AccountDeleted;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_401_when_account_deletion_is_unauthenticated(): void
    {
        $this->deleteJson('/api/v1/me', [
            'current_password' => 'password',
        ])->assertUnauthorized();
    }

    public function test_account_deletion_requires_the_correct_current_password(): void
    {
        Queue::fake([SendQueuedNotifications::class]);
        $user = User::factory()->create([
            'email' => 'account-owner@example.test',
            'password' => 'current-password',
        ]);
        $token = $user->createToken('account-deletion')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me', ['current_password' => 'wrong-password'])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.current_password.0',
                'The password is incorrect.'
            );

        $this->assertModelExists($user->fresh());
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Queue::assertNothingPushed();
    }

    public function test_account_deletion_requires_a_current_password(): void
    {
        Queue::fake([SendQueuedNotifications::class]);
        $user = User::factory()->create();
        $token = $user->createToken('missing-delete-password')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me', [])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.current_password.0',
                'The current password field is required.'
            );

        $this->assertModelExists($user->fresh());
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Queue::assertNothingPushed();
    }

    public function test_valid_password_soft_deletes_account_revokes_access_and_queues_notice(): void
    {
        Queue::fake([SendQueuedNotifications::class]);
        Storage::fake('public');
        $user = User::factory()->create([
            'name' => 'Account Owner',
            'email' => 'account-owner@example.test',
            'phone' => '09123456789',
            'password' => 'current-password',
        ]);
        $avatarPath = 'avatars/'.$user->getKey().'/avatar.png';
        Storage::disk('public')->put($avatarPath, 'avatar');
        $user->forceFill([
            'pending_email' => 'pending-owner@example.test',
            'avatar_path' => $avatarPath,
        ])->save();
        $token = $user->createToken('deleted-account-device')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me', ['current_password' => 'current-password'])
            ->assertOk()
            ->assertJsonPath('data.account_deleted', true)
            ->assertJsonPath('data.notification_queued', true);

        $this->assertSoftDeleted('users', ['id' => $user->getKey()]);
        $this->assertDatabaseHas('users', [
            'id' => $user->getKey(),
            'name' => 'Deleted account',
            'email' => 'deleted-'.$user->getKey().'@accounts.invalid',
            'pending_email' => null,
            'phone' => null,
            'avatar_path' => null,
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        Storage::disk('public')->assertMissing($avatarPath);
        Queue::assertPushedTimes(SendQueuedNotifications::class, 1);

        $notificationJob = Queue::pushed(SendQueuedNotifications::class)->first();
        $this->assertInstanceOf(SendQueuedNotifications::class, $notificationJob);
        $this->assertInstanceOf(AccountDeleted::class, $notificationJob->notification);
        $this->assertTrue($notificationJob->shouldBeEncrypted);
        $this->assertSame(
            'account-owner@example.test',
            $notificationJob->notifiables->first()->routes['mail']
        );

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        Notification::fake();
        $this->postJson('/api/v1/register', [
            'name' => 'New Account',
            'email' => 'account-owner@example.test',
            'password' => 'new-account-password',
            'password_confirmation' => 'new-account-password',
        ])->assertCreated()
            ->assertJsonPath('data.user.email', 'account-owner@example.test');
    }

    public function test_account_deletion_succeeds_when_confirmation_cannot_be_queued(): void
    {
        $user = User::factory()->create([
            'email' => 'account-owner@example.test',
            'password' => 'current-password',
        ]);
        $token = $user->createToken('queue-failure-account')->plainTextToken;
        $this->mock(Dispatcher::class)
            ->shouldReceive('send')
            ->once()
            ->andThrow(new RuntimeException('Queue unavailable.'));
        Log::shouldReceive('error')
            ->once()
            ->with('Unable to queue an account deletion notification.', [
                'user_id' => $user->getKey(),
                'exception_class' => RuntimeException::class,
            ]);

        $this->withToken($token)
            ->deleteJson('/api/v1/me', ['current_password' => 'current-password'])
            ->assertOk()
            ->assertJsonPath('data.account_deleted', true)
            ->assertJsonPath('data.notification_queued', false);

        $this->assertSoftDeleted('users', ['id' => $user->getKey()]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public static function administrativeRoles(): array
    {
        return [
            'admin' => [UserRole::ADMIN],
            'platform owner' => [UserRole::PLATFORM_OWNER],
        ];
    }

    #[DataProvider('administrativeRoles')]
    public function test_returns_403_when_an_administrator_attempts_self_deletion(
        UserRole $role
    ): void {
        Queue::fake([SendQueuedNotifications::class]);
        $user = User::factory()->create([
            'role' => $role,
            'password' => 'current-password',
        ]);
        $token = $user->createToken('administrator-account')->plainTextToken;

        $this->withToken($token)
            ->deleteJson('/api/v1/me', ['current_password' => 'current-password'])
            ->assertForbidden();

        $this->assertModelExists($user->fresh());
        $this->assertDatabaseCount('personal_access_tokens', 1);
        Queue::assertNothingPushed();
    }
}

<?php

namespace Tests\Feature\Actions\V1\User;

use App\Actions\V1\User\RecordUserAccessAudit;
use App\Actions\V1\User\RejectPendingOrganizerRequestsAfterRoleChange;
use App\Actions\V1\User\UpdateUserAccess;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\OrganizerRequest;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class UpdateUserAccessTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
    }

    public function test_it_updates_only_the_requested_access_fields(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);

        $actor = $this->admin();
        $updated = app(UpdateUserAccess::class)->execute($actor, $user, [
            'role' => UserRole::ORGANIZER->value,
        ]);

        $this->assertSame(UserRole::ORGANIZER, $updated->role);
        $this->assertSame(UserStatus::ACTIVE, $updated->status);
        $this->assertDatabaseHas('user_access_audits', [
            'actor_id' => $actor->id,
            'subject_id' => $user->id,
            'event_type' => 'access_updated',
        ]);
    }

    public function test_it_reads_the_admin_role_and_status_from_the_database(): void
    {
        $actor = User::factory()->create(['role' => UserRole::ADMIN]);
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);

        $updated = app(UpdateUserAccess::class)->execute($actor, $user, [
            'role' => UserRole::ORGANIZER->value,
        ]);

        $this->assertSame(UserRole::ORGANIZER, $updated->role);
        $this->assertDatabaseHas('user_access_audits', [
            'actor_id' => $actor->id,
            'subject_id' => $user->id,
        ]);
    }

    public function test_it_revokes_existing_tokens_when_suspending_a_user(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);
        $user->createToken('one');
        $user->createToken('two');

        $actor = $this->admin();
        $updated = app(UpdateUserAccess::class)->execute($actor, $user, [
            'status' => UserStatus::SUSPENDED->value,
        ]);

        $this->assertSame(UserStatus::SUSPENDED, $updated->status);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => $user->getMorphClass(),
        ]);
        $audit = $user->accessAudits()->firstOrFail();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame([
            'status' => ['from' => 'active', 'to' => 'suspended'],
        ], $audit->changes);
    }

    public function test_it_revokes_existing_tokens_when_the_role_changes(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);
        $user->createToken('before-role-change');

        $actor = $this->admin();
        $updated = app(UpdateUserAccess::class)->execute($actor, $user, [
            'role' => UserRole::ORGANIZER->value,
        ]);

        $this->assertSame(UserRole::ORGANIZER, $updated->role);
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => $user->getMorphClass(),
        ]);
        $audit = $user->accessAudits()->firstOrFail();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame([
            'role' => ['from' => 'customer', 'to' => 'organizer'],
        ], $audit->changes);
    }

    public function test_it_keeps_tokens_when_the_role_does_not_change(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);
        $user->createToken('unchanged-role');

        app(UpdateUserAccess::class)->execute($this->admin(), $user, [
            'role' => UserRole::CUSTOMER->value,
        ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => $user->getMorphClass(),
            'name' => 'unchanged-role',
        ]);
        $this->assertDatabaseCount('user_access_audits', 0);
    }

    public function test_it_rejects_admin_targets_even_if_called_without_the_http_policy(): void
    {
        $admin = User::factory()->create([
            'role' => UserRole::ADMIN,
            'status' => UserStatus::ACTIVE,
        ]);
        $actor = $this->admin();

        try {
            app(UpdateUserAccess::class)->execute($actor, $admin, [
                'status' => UserStatus::SUSPENDED->value,
            ]);
            $this->fail('Expected admin account update to be rejected.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::ADMIN_ACCOUNT_PROTECTED, $exception->errorCode);
            $this->assertSame(409, $exception->errorCode->httpStatus());
        }

        $this->assertSame(UserRole::ADMIN, $admin->fresh()->role);
        $this->assertSame(UserStatus::ACTIVE, $admin->fresh()->status);
    }

    public function test_it_rejects_promoting_a_suspended_account_to_admin(): void
    {
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::SUSPENDED,
        ]);
        $actor = User::factory()->create(['role' => UserRole::PLATFORM_OWNER]);

        try {
            app(UpdateUserAccess::class)->execute($actor, $user, [
                'role' => UserRole::ADMIN->value,
            ]);
            $this->fail('Expected suspended account promotion to be rejected.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::ADMIN_MUST_REMAIN_ACTIVE, $exception->errorCode);
            $this->assertSame(422, $exception->errorCode->httpStatus());
        }

        $this->assertSame(UserRole::CUSTOMER, $user->fresh()->role);
        $this->assertSame(UserStatus::SUSPENDED, $user->fresh()->status);
    }

    public function test_user_change_and_audit_entry_roll_back_together(): void
    {
        $actor = $this->admin();
        $user = User::factory()->create([
            'role' => UserRole::CUSTOMER,
            'status' => UserStatus::ACTIVE,
        ]);
        $user->createToken('before-change');

        $this->mock(RecordUserAccessAudit::class)
            ->shouldReceive('execute')
            ->once()
            ->andThrow(new RuntimeException('Audit storage failed.'));

        try {
            app(UpdateUserAccess::class)->execute($actor, $user, [
                'role' => UserRole::ORGANIZER->value,
            ]);
            $this->fail('Expected the audit failure to roll back the user update.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Audit storage failed.', $exception->getMessage());
        }

        $this->assertSame(UserRole::CUSTOMER, $user->fresh()->role);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => $user->getMorphClass(),
            'name' => 'before-change',
        ]);
        $this->assertDatabaseCount('user_access_audits', 0);
    }

    public function test_user_role_change_and_pending_request_rejection_roll_back_together(): void
    {
        $actor = $this->admin();
        $user = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $request = OrganizerRequest::create([
            'user_id' => $user->id,
            'message' => 'I want to organize technology events.',
            'status' => OrganizerRequestStatus::PENDING,
        ]);

        $this->mock(RejectPendingOrganizerRequestsAfterRoleChange::class)
            ->shouldReceive('execute')
            ->once()
            ->andThrow(new RuntimeException('Request storage failed.'));

        try {
            app(UpdateUserAccess::class)->execute($actor, $user, [
                'role' => UserRole::ORGANIZER->value,
            ]);
            $this->fail('Expected pending request update failure to roll back the role change.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Request storage failed.', $exception->getMessage());
        }

        $this->assertSame(UserRole::CUSTOMER, $user->fresh()->role);
        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertNull($request->fresh()->reviewed_by);
        $this->assertDatabaseCount('user_access_audits', 0);
    }
}

<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Actions\V1\User\RecordUserAccessAudit;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\UserAccessAudit;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class ApproveOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_approval_requires_authentication(): void
    {
        $this->patchJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav/approve')->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_is_forbidden_from_approving_a_request(UserRole $role): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser($role));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/approve")
            ->assertForbidden()
            ->assertJsonPath(
                'errors.0.message',
                'You do not have permission to approve organizer requests.'
            );

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_admin_approval_records_reviewer_and_promotes_the_request_owner(): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $admin = $this->makeUser(UserRole::ADMIN);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/approve")
            ->assertOk()
            ->assertJsonPath('message', 'Organizer request approved successfully.')
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.reviewed_by', $admin->id)
            ->assertJsonPath('data.rejection_reason', null)
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.user.role', 'organizer')
            ->assertJsonPath('data.reviewer.id', $admin->id);

        $this->assertSame(UserRole::ORGANIZER, $owner->fresh()->role);
        $audit = $owner->accessAudits()->firstOrFail();
        $this->assertSame($admin->id, $audit->actor_id);
        $this->assertSame(UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED, $audit->event_type);
        $this->assertSame([
            'role' => ['from' => 'customer', 'to' => 'organizer'],
        ], $audit->changes);
        $this->assertDatabaseHas('organizer_requests', [
            'id' => $request->id,
            'status' => OrganizerRequestStatus::APPROVED->value,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertNotNull($request->fresh()->reviewed_at);
    }

    public static function usersNoLongerEligibleForApproval(): array
    {
        return [
            'already organizer' => [UserRole::ORGANIZER],
            'promoted to admin' => [UserRole::ADMIN],
            'promoted to platform owner' => [UserRole::PLATFORM_OWNER],
        ];
    }

    #[DataProvider('usersNoLongerEligibleForApproval')]
    public function test_admin_cannot_approve_a_request_after_the_owner_role_changed(
        UserRole $role
    ): void {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $owner->forceFill(['role' => $role])->save();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_USER_NOT_ELIGIBLE')
            ->assertApiValidationErrors('user');

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertSame($role, $owner->fresh()->role);
        $this->assertDatabaseCount('user_access_audits', 0);
    }

    public function test_approval_and_role_audit_roll_back_together_if_audit_storage_fails(): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->mock(RecordUserAccessAudit::class)
            ->shouldReceive('execute')
            ->once()
            ->andThrow(new RuntimeException('Audit storage failed.'));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/approve")
            ->assertServerError();

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertSame(UserRole::CUSTOMER, $owner->fresh()->role);
        $this->assertDatabaseCount('user_access_audits', 0);
    }

    public function test_admin_gets_not_found_for_a_missing_request(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav/approve')->assertNotFound();
    }

    public static function previouslyReviewedStatuses(): array
    {
        return [
            'approved' => [OrganizerRequestStatus::APPROVED],
            'rejected' => [OrganizerRequestStatus::REJECTED],
            'cancelled' => [OrganizerRequestStatus::CANCELLED],
        ];
    }

    #[DataProvider('previouslyReviewedStatuses')]
    public function test_admin_cannot_approve_a_request_that_is_not_pending(
        OrganizerRequestStatus $status
    ): void {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner, $status);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/approve")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_REQUEST_ALREADY_REVIEWED')
            ->assertJsonPath('errors.0.details.fields.request.0', 'This organizer request has already been reviewed.');

        $this->assertSame($status, $request->fresh()->status);
        $this->assertSame(UserRole::CUSTOMER, $owner->fresh()->role);
    }
}

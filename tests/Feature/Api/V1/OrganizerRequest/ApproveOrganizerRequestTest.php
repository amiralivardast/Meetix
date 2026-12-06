<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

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
                'message',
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
        $this->assertDatabaseHas('organizer_requests', [
            'id' => $request->id,
            'status' => OrganizerRequestStatus::APPROVED->value,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertNotNull($request->fresh()->reviewed_at);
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
            ->assertUnprocessable()
            ->assertJsonPath('errors.request.0', 'This request has already been reviewed.');

        $this->assertSame($status, $request->fresh()->status);
        $this->assertSame(UserRole::CUSTOMER, $owner->fresh()->role);
    }
}

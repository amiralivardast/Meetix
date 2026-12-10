<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class RejectOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_rejection_requires_authentication(): void
    {
        $this->patchJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav/reject', [
            'rejection_reason' => 'The request does not meet requirements.',
        ])->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_is_forbidden_from_rejecting_a_request(UserRole $role): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser($role));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/reject", [
            'rejection_reason' => 'The request does not meet requirements.',
        ])
            ->assertForbidden()
            ->assertJsonPath(
                'errors.0.message',
                'You do not have permission to reject organizer requests.'
            );

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
    }

    public function test_non_admin_is_forbidden_before_rejection_validation_runs(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->patchJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav/reject', [])
            ->assertForbidden()
            ->assertJsonPath(
                'errors.0.message',
                'You do not have permission to reject organizer requests.'
            );
    }

    public function test_admin_can_reject_a_request_with_a_reason(): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $admin = $this->makeUser(UserRole::ADMIN);
        $reason = 'Please provide more event planning details.';
        $this->actingAs($admin);

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/reject", [
            'rejection_reason' => $reason,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Organizer request rejected successfully.')
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.rejection_reason', $reason)
            ->assertJsonPath('data.reviewed_by', $admin->id)
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.reviewer.id', $admin->id);

        $this->assertSame(UserRole::CUSTOMER, $owner->fresh()->role);
        $this->assertDatabaseHas('organizer_requests', [
            'id' => $request->id,
            'status' => OrganizerRequestStatus::REJECTED->value,
            'rejection_reason' => $reason,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertNotNull($request->fresh()->reviewed_at);
        $this->assertDatabaseCount('user_access_audits', 0);
    }

    public static function invalidReasons(): array
    {
        return [
            'missing' => [null, 'The rejection reason field is required.'],
            'not a string' => [123, 'The rejection reason field must be a string.'],
            'too short' => ['Nope', 'The rejection reason field must be at least 5 characters.'],
            'too long' => [str_repeat('a', 1001), 'The rejection reason field must not be greater than 1000 characters.'],
        ];
    }

    #[DataProvider('invalidReasons')]
    public function test_invalid_rejection_reason_does_not_change_the_request(
        mixed $reason,
        string $expectedMessage
    ): void {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/reject", [
            'rejection_reason' => $reason,
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.rejection_reason.0', $expectedMessage);

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
        $this->assertNull($request->fresh()->reviewed_by);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_admin_gets_not_found_for_a_missing_request(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav/reject', [
            'rejection_reason' => 'The request does not meet requirements.',
        ])->assertNotFound();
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
    public function test_admin_cannot_reject_a_request_that_is_not_pending(
        OrganizerRequestStatus $status
    ): void {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner, $status);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/organizer-requests/{$request->ulid}/reject", [
            'rejection_reason' => 'The request does not meet requirements.',
        ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_REQUEST_ALREADY_REVIEWED')
            ->assertJsonPath('errors.0.details.fields.request.0', 'This organizer request has already been reviewed.');

        $this->assertSame($status, $request->fresh()->status);
    }
}

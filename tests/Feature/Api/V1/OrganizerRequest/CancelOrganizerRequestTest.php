<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class CancelOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_cancellation_requires_authentication(): void
    {
        $this->deleteJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav')->assertUnauthorized();
    }

    public function test_customer_can_cancel_their_pending_request_without_deleting_it(): void
    {
        $customer = $this->makeUser();
        $request = $this->makeOrganizerRequest($customer);
        $this->actingAs($customer);

        $this->deleteJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertOk()
            ->assertJsonPath('message', 'Organizer request cancelled successfully.')
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.user.id', $customer->id)
            ->assertJsonPath('data.reviewer', null)
            ->assertJsonStructure(['data' => ['cancelled_at']]);

        $this->assertDatabaseHas('organizer_requests', [
            'id' => $request->id,
            'user_id' => $customer->id,
            'status' => OrganizerRequestStatus::CANCELLED->value,
        ]);
        $this->assertNotNull($request->fresh()->cancelled_at);
        $this->assertDatabaseCount('organizer_requests', 1);
    }

    public static function rolesThatCannotCancel(): array
    {
        return [
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('rolesThatCannotCancel')]
    public function test_non_customer_roles_cannot_cancel_requests(UserRole $role): void
    {
        $owner = $this->makeUser();
        $request = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser($role));

        $this->deleteJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'FORBIDDEN')
            ->assertJsonPath('errors.0.message', 'Only customers can cancel organizer requests.');

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
    }

    public function test_customer_cannot_cancel_another_users_request_or_learn_if_it_exists(): void
    {
        $request = $this->makeOrganizerRequest($this->makeUser());
        $this->actingAs($this->makeUser());

        $message = 'You do not have permission to cancel this organizer request.';
        $this->deleteJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', $message);
        $this->deleteJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', $message);

        $this->assertSame(OrganizerRequestStatus::PENDING, $request->fresh()->status);
    }

    public static function nonPendingStatuses(): array
    {
        return [
            'approved' => [OrganizerRequestStatus::APPROVED],
            'rejected' => [OrganizerRequestStatus::REJECTED],
            'cancelled' => [OrganizerRequestStatus::CANCELLED],
        ];
    }

    #[DataProvider('nonPendingStatuses')]
    public function test_customer_cannot_cancel_a_request_that_is_not_pending(
        OrganizerRequestStatus $status
    ): void {
        $customer = $this->makeUser();
        $request = $this->makeOrganizerRequest($customer, $status);
        $this->actingAs($customer);

        $this->deleteJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_REQUEST_NOT_CANCELLABLE')
            ->assertJsonPath(
                'errors.0.details.fields.organizer_request.0',
                'This organizer request cannot be cancelled.'
            );

        $this->assertSame($status, $request->fresh()->status);
        $this->assertDatabaseCount('organizer_requests', 1);
    }
}

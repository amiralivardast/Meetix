<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_customer_can_submit_a_request_and_it_is_saved_as_pending(): void
    {
        $customer = $this->makeUserWithVerifiedPhone();
        $this->actingAs($customer);

        $response = $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])
            ->assertCreated()
            ->assertJsonPath('message', 'Organizer request submitted successfully.')
            ->assertJsonPath('data.user_id', $customer->id)
            ->assertJsonPath('data.message', $this->validMessage())
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.reviewed_by', null)
            ->assertJsonPath('data.rejection_reason', null)
            ->assertJsonPath('data.user.id', $customer->id)
            ->assertJsonPath('data.user.email', $customer->email)
            ->assertJsonPath('data.user.role', 'customer')
            ->assertJsonPath('data.reviewer', null);

        $requestId = $response->json('data.id');
        $this->assertDatabaseHas('organizer_requests', [
            'id' => $requestId,
            'user_id' => $customer->id,
            'message' => $this->validMessage(),
            'status' => OrganizerRequestStatus::PENDING->value,
        ]);
        $this->assertDatabaseCount('organizer_requests', 1);
    }

    public function test_customer_without_a_verified_phone_receives_422_and_request_is_not_created(): void
    {
        $customer = $this->makeUser()->forceFill([
            'phone' => '09123456789',
            'phone_verified_at' => null,
        ]);
        $customer->save();
        $this->actingAs($customer);

        $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_PHONE_NOT_VERIFIED')
            ->assertJsonPath(
                'errors.0.details.fields.phone.0',
                'Verify your phone number before requesting organizer access.'
            );

        $this->assertDatabaseCount('organizer_requests', 0);
    }

    public function test_request_requires_authentication(): void
    {
        $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])->assertUnauthorized();

        $this->assertDatabaseCount('organizer_requests', 0);
    }

    public static function rolesThatCannotSubmit(): array
    {
        return [
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('rolesThatCannotSubmit')]
    public function test_non_customer_roles_are_forbidden(UserRole $role): void
    {
        $this->actingAs($this->makeUser($role));

        $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])->assertForbidden()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_REQUEST_CUSTOMER_ONLY');

        $this->assertDatabaseCount('organizer_requests', 0);
    }

    public static function invalidMessages(): array
    {
        return [
            'missing' => [null, 'The message field is required.'],
            'not a string' => [123, 'The message field must be a string.'],
            'too short' => ['Too short', 'The message field must be at least 20 characters.'],
            'too long' => [str_repeat('a', 2001), 'The message field must not be greater than 2000 characters.'],
        ];
    }

    #[DataProvider('invalidMessages')]
    public function test_invalid_message_is_rejected_without_creating_a_request(
        mixed $message,
        string $expectedMessage
    ): void {
        $this->actingAs($this->makeUser());

        $this->postJson('/api/v1/organizer-requests', ['message' => $message])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.message.0', $expectedMessage);

        $this->assertDatabaseCount('organizer_requests', 0);
    }

    public function test_customer_cannot_create_a_second_request_while_one_is_pending(): void
    {
        $customer = $this->makeUserWithVerifiedPhone();
        $this->makeOrganizerRequest($customer);
        $this->actingAs($customer);

        $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'ORGANIZER_REQUEST_ALREADY_PENDING')
            ->assertJsonPath('errors.0.details.fields.request.0', 'You already have a pending organizer request.');

        $this->assertDatabaseCount('organizer_requests', 1);
    }

    public static function priorStatusesAllowResubmission(): array
    {
        return [
            'rejected' => [OrganizerRequestStatus::REJECTED],
            'cancelled' => [OrganizerRequestStatus::CANCELLED],
        ];
    }

    #[DataProvider('priorStatusesAllowResubmission')]
    public function test_customer_can_submit_again_after_a_non_pending_request(
        OrganizerRequestStatus $status
    ): void {
        $customer = $this->makeUserWithVerifiedPhone();
        $this->makeOrganizerRequest($customer, $status);
        $this->actingAs($customer);

        $this->postJson('/api/v1/organizer-requests', [
            'message' => $this->validMessage(),
        ])->assertCreated();

        $this->assertDatabaseCount('organizer_requests', 2);
        $this->assertDatabaseHas('organizer_requests', [
            'user_id' => $customer->id,
            'status' => OrganizerRequestStatus::PENDING->value,
        ]);
    }
}

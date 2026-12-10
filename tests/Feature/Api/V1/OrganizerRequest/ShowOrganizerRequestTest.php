<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowOrganizerRequestTest extends OrganizerRequestTestCase
{
    public function test_show_requires_authentication(): void
    {
        $this->getJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav')->assertUnauthorized();
    }

    public function test_customer_can_view_their_own_request(): void
    {
        $customer = $this->makeUser();
        $request = $this->makeOrganizerRequest($customer);
        $this->actingAs($customer);

        $this->getJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.ulid', $request->ulid)
            ->assertJsonPath('data.user_id', $customer->id)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.user.id', $customer->id)
            ->assertJsonPath('data.user.email', $customer->email)
            ->assertJsonPath('data.reviewer', null);
    }

    public function test_admin_can_view_another_users_request(): void
    {
        $owner = $this->makeUser();
        $reviewer = $this->makeUser(UserRole::ADMIN);
        $request = $this->makeOrganizerRequest($owner, OrganizerRequestStatus::APPROVED);
        $request->reviewed_by = $reviewer->id;
        $request->save();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->getJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id)
            ->assertJsonPath('data.user_id', $owner->id)
            ->assertJsonPath('data.user.id', $owner->id)
            ->assertJsonPath('data.reviewer.id', $reviewer->id)
            ->assertJsonPath('data.reviewer.name', $reviewer->name);

        $this->assertSame(
            ['id', 'name', 'email', 'role'],
            array_keys($response->json('data.user'))
        );
        $this->assertSame(
            ['id', 'name'],
            array_keys($response->json('data.reviewer'))
        );
    }

    public function test_organizer_request_id_is_not_accepted_as_a_route_identifier(): void
    {
        $request = $this->makeOrganizerRequest($this->makeUser());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson("/api/v1/organizer-requests/{$request->id}")
            ->assertNotFound();
    }

    public function test_organizer_can_view_their_own_request(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $request = $this->makeOrganizerRequest($organizer, OrganizerRequestStatus::APPROVED);
        $this->actingAs($organizer);

        $this->getJson("/api/v1/organizer-requests/{$request->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $request->id);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_non_admin_cannot_view_another_users_request_or_learn_if_it_exists(
        UserRole $role
    ): void {
        $owner = $this->makeUser();
        $existingRequest = $this->makeOrganizerRequest($owner);
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/organizer-requests/{$existingRequest->ulid}")
            ->assertForbidden()
            ->assertJsonPath(
                'errors.0.message',
                'You do not have permission to access this organizer request.'
            );
        $this->getJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav')
            ->assertForbidden()
            ->assertJsonPath(
                'errors.0.message',
                'You do not have permission to access this organizer request.'
            );
    }

    public function test_admin_gets_not_found_for_a_missing_request(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/organizer-requests/01arz3ndektsv4rrffq69g5fav')->assertNotFound();
    }
}

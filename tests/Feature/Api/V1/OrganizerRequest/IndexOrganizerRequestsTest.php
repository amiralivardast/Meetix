<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexOrganizerRequestsTest extends OrganizerRequestTestCase
{
    public function test_index_requires_authentication(): void
    {
        $this->getJson('/api/v1/organizer-requests')->assertUnauthorized();
    }

    public static function accountRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('accountRoles')]
    public function test_non_admin_sees_only_their_own_requests(UserRole $role): void
    {
        $user = $this->makeUser($role);
        $otherUser = $this->makeUser();
        $ownRequest = $this->makeOrganizerRequest($user);
        $this->makeOrganizerRequest($otherUser);
        $this->actingAs($user);

        $response = $this->getJson('/api/v1/organizer-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.current_page', 1)
            ->assertJsonPath('meta.per_page', 15);

        $this->assertSame([$ownRequest->id], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_admin_sees_all_requests_with_pending_first_and_cancelled_last(): void
    {
        $owner = $this->makeUser();
        $cancelled = $this->makeOrganizerRequest($owner, OrganizerRequestStatus::CANCELLED);
        $approved = $this->makeOrganizerRequest($owner, OrganizerRequestStatus::APPROVED);
        $pending = $this->makeOrganizerRequest($owner, OrganizerRequestStatus::PENDING);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->getJson('/api/v1/organizer-requests')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $requests = collect($response->json('data'));
        $this->assertSame(
            [$pending->id, $approved->id, $cancelled->id],
            $requests->pluck('id')->all()
        );
        $this->assertSame($owner->email, $requests->first()['user']['email']);
        $this->assertArrayHasKey('reviewer', $requests->first());
        $this->assertSame(
            ['pending', 'approved', 'cancelled'],
            $requests->pluck('status')->all()
        );
    }

    public function test_index_returns_pagination_metadata_and_limits_results_to_fifteen(): void
    {
        $owner = $this->makeUser();
        foreach (range(1, 16) as $_) {
            $this->makeOrganizerRequest($owner);
        }
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/organizer-requests')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
    }
}

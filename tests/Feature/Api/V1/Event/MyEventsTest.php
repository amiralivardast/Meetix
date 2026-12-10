<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;

class MyEventsTest extends EventTestCase
{
    public function test_organizer_sees_only_events_they_own_across_all_statuses(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $ownPending = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $ownPublished = $this->makeEvent(owner: $owner);
        $other = $this->makeEvent(status: EventStatus::PENDING);
        $this->actingAs($owner);

        $response = $this->getJson('/api/v1/my-events')->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$ownPending->id, $ownPublished->id], $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_admin_my_events_means_events_owned_by_admin_not_every_event(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $own = $this->makeEvent(owner: $admin);
        $other = $this->makeEvent();
        $this->actingAs($admin);

        $this->getJson('/api/v1/my-events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonMissing(['id' => $other->id]);
    }

    public function test_customer_is_forbidden_and_guest_is_unauthenticated(): void
    {
        $this->getJson('/api/v1/my-events')->assertUnauthorized();

        $this->actingAs($this->makeUser(UserRole::CUSTOMER));
        $this->getJson('/api/v1/my-events')
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'This action is unauthorized.');
    }

    public function test_organizer_can_filter_own_events_without_accessing_another_organizers_records(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $own = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $other = $this->makeEvent(status: EventStatus::PENDING);
        $this->actingAs($owner);

        $this->getJson('/api/v1/my-events?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $own->id)
            ->assertJsonMissing(['id' => $other->id]);
    }
}

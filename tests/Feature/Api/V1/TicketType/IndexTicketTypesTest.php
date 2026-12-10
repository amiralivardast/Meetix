<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexTicketTypesTest extends TicketTypeTestCase
{
    public function test_guest_can_list_active_ticket_types_of_a_published_event(): void
    {
        $event = $this->makeEvent();
        $active = $this->makeTicketType($event);
        $this->makeTicketType($event, ['name' => 'Hidden', 'is_active' => false]);

        $response = $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$active->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame($event->id, $response->json('data.0.relationships.event.id'));
    }

    public static function publicRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'non-owner organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('publicRoles')]
    public function test_customer_and_non_owner_organizer_see_active_ticket_types_only(UserRole $role): void
    {
        $event = $this->makeEvent();
        $active = $this->makeTicketType($event);
        $this->makeTicketType($event, ['name' => 'Hidden', 'is_active' => false]);
        $this->actingAs($this->makeUser($role));

        $response = $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([$active->id], collect($response->json('data'))->pluck('id')->all());
    }

    public function test_event_owner_and_admin_can_see_inactive_ticket_types(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $this->makeTicketType($event);
        $this->makeTicketType($event, ['name' => 'Inactive', 'is_active' => false]);

        foreach ([$owner, $this->makeUser(UserRole::ADMIN)] as $user) {
            $this->actingAs($user);
            $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
                ->assertOk()
                ->assertJsonPath('meta.total', 2)
                ->assertJsonCount(2, 'data');
        }
    }

    public function test_owner_can_manage_ticket_types_of_a_non_published_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $active = $this->makeTicketType($event);
        $this->makeTicketType($event, ['name' => 'Inactive', 'is_active' => false]);
        $this->actingAs($owner);

        $response = $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->assertCount(2, $response->json('data'));
        $this->assertNotNull($active->id);
    }

    public function test_unrelated_users_cannot_discover_a_non_published_event(): void
    {
        $event = $this->makeEvent(status: EventStatus::PENDING);
        $this->makeTicketType($event);

        $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
            ->assertNotFound()
            ->assertJsonPath('errors.0.message', 'Event not found.');

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
                ->assertNotFound()
                ->assertJsonPath('errors.0.message', 'Event not found.');
        }
    }

    public function test_missing_event_returns_not_found(): void
    {
        $this->getJson('/api/v1/events/missing-event/ticket-types')
            ->assertNotFound()
            ->assertJsonPath('errors.0.message', 'Event not found.');
    }

    public function test_list_paginates_ticket_types_at_fifteen_per_page(): void
    {
        $event = $this->makeEvent();
        foreach (range(1, 16) as $number) {
            $this->makeTicketType($event, ['name' => "Type {$number}"]);
        }

        $this->getJson("/api/v1/events/{$event->slug}/ticket-types")
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
    }
}

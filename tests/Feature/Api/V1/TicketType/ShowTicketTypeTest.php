<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowTicketTypeTest extends TicketTypeTestCase
{
    public function test_guest_can_view_an_active_ticket_type_for_a_published_event(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, [
            'capacity' => 10,
            'reserved_quantity' => 4,
        ]);

        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticketType->id)
            ->assertJsonPath('data.ulid', $ticketType->ulid)
            ->assertJsonPath('data.attributes.name', 'General')
            ->assertJsonPath('data.attributes.capacity', 10)
            ->assertJsonPath('data.attributes.reserved_quantity', 4)
            ->assertJsonPath('data.attributes.available_quantity', 6)
            ->assertJsonPath('data.attributes.is_sold_out', false)
            ->assertJsonPath('data.relationships.event.id', $event->id);
    }

    public function test_ticket_type_id_is_not_accepted_as_a_route_identifier(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());

        $this->getJson("/api/v1/ticket-types/{$ticketType->id}")
            ->assertNotFound();
    }

    public static function publicRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'non-owner organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('publicRoles')]
    public function test_customer_and_non_owner_organizer_can_view_active_ticket_type(UserRole $role): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertOk()
            ->assertJsonPath('data.id', $ticketType->id);
    }

    public function test_event_owner_and_admin_can_view_inactive_ticket_type(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $ticketType = $this->makeTicketType($event, ['is_active' => false]);

        foreach ([$owner, $this->makeUser(UserRole::ADMIN)] as $user) {
            $this->actingAs($user);
            $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")
                ->assertOk()
                ->assertJsonPath('data.attributes.is_active', false);
        }
    }

    public function test_guest_cannot_discover_inactive_ticket_type(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent(), ['is_active' => false]);

        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")->assertNotFound();
    }

    public static function rolesThatCannotSeeInactiveType(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'non-owner organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('rolesThatCannotSeeInactiveType')]
    public function test_inactive_ticket_type_is_not_found_for_non_managers(UserRole $role): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['is_active' => false]);
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")->assertNotFound();
    }

    public function test_unpublished_event_is_visible_to_owner_but_hidden_from_unrelated_roles(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $ticketType = $this->makeTicketType($event);

        $this->actingAs($owner);
        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")->assertOk();

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")
                ->assertNotFound()
                ->assertJsonPath('message', 'Ticket type not found.');
        }

    }

    public function test_guest_cannot_discover_ticket_type_for_unpublished_event(): void
    {
        $event = $this->makeEvent(status: EventStatus::PENDING);
        $ticketType = $this->makeTicketType($event);

        $this->getJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Ticket type not found.');
    }

    public function test_missing_ticket_type_returns_not_found(): void
    {
        $this->getJson('/api/v1/ticket-types/01arz3ndektsv4rrffq69g5fav')
            ->assertNotFound()
            ->assertJsonPath('message', 'Ticket type not found.');
    }
}

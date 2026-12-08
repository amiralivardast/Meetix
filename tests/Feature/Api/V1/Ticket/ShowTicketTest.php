<?php

namespace Tests\Feature\Api\V1\Ticket;

use App\Enums\TicketStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowTicketTest extends TicketTestCase
{
    public static function permittedRoles(): array
    {
        return [
            'ticket owner' => [UserRole::CUSTOMER, 'owner'],
            'event organizer' => [UserRole::ORGANIZER, 'organizer'],
            'admin' => [UserRole::ADMIN, 'admin'],
        ];
    }

    #[DataProvider('permittedRoles')]
    public function test_ticket_owner_event_organizer_and_admin_can_view_ticket(UserRole $role, string $identity): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $fixture = $this->makeIssuedTicket($customer, $organizer);
        $viewer = match ($identity) {
            'owner' => $customer,
            'organizer' => $organizer,
            default => $this->makeUser(UserRole::ADMIN),
        };

        $this->actingAs($viewer)
            ->getJson("/api/v1/tickets/{$fixture['ticket']->ticket_code}")
            ->assertOk()
            ->assertJsonPath('data.ticket_code', $fixture['ticket']->ticket_code)
            ->assertJsonPath('data.attributes.status', TicketStatus::ACTIVE->value)
            ->assertJsonPath('data.attributes.attendee_name', $customer->name)
            ->assertJsonPath('data.attributes.attendee_email', $customer->email)
            ->assertJsonPath('data.relationships.booking.booking_number', $fixture['booking']->booking_number)
            ->assertJsonPath('data.relationships.event.slug', $fixture['event']->slug)
            ->assertJsonPath('data.relationships.ticket_type.ulid', $fixture['ticketType']->ulid)
            ->assertJsonMissingPath('data.id');
    }

    public static function deniedViewers(): array
    {
        return [
            'different customer' => [UserRole::CUSTOMER, 'customer'],
            'unrelated organizer' => [UserRole::ORGANIZER, 'organizer'],
        ];
    }

    #[DataProvider('deniedViewers')]
    public function test_unrelated_customer_and_organizer_cannot_view_ticket(UserRole $role, string $kind): void
    {
        $fixture = $this->makeIssuedTicket(
            $this->makeUser(UserRole::CUSTOMER),
            $this->makeUser(UserRole::ORGANIZER)
        );
        $viewer = $this->makeUser($role);

        $this->actingAs($viewer)
            ->getJson("/api/v1/tickets/{$fixture['ticket']->ticket_code}")
            ->assertForbidden();
    }

    public function test_guest_cannot_view_ticket(): void
    {
        $fixture = $this->makeIssuedTicket($this->makeUser(UserRole::CUSTOMER));

        $this->getJson("/api/v1/tickets/{$fixture['ticket']->ticket_code}")->assertUnauthorized();
    }

    public function test_unknown_ticket_code_returns_404(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->getJson('/api/v1/tickets/01J00000000000000000000000')
            ->assertNotFound();
    }

    public function test_ticket_route_does_not_resolve_internal_numeric_id(): void
    {
        $fixture = $this->makeIssuedTicket($this->makeUser(UserRole::CUSTOMER));
        $this->actingAs($fixture['booking']->user)
            ->getJson("/api/v1/tickets/{$fixture['ticket']->id}")
            ->assertNotFound();
    }
}

<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class DeleteTicketTypeTest extends TicketTypeTestCase
{
    public function test_admin_can_delete_ticket_type_without_bookings(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertOk()
            ->assertJsonPath('message', 'Ticket type deleted successfully.');

        $this->assertDatabaseMissing('ticket_types', ['id' => $ticketType->id]);
    }

    public function test_admin_cannot_delete_ticket_types_for_cancelled_or_completed_events(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $ticketType = $this->makeTicketType($this->makeEvent(status: $status));
            $this->actingAs($admin);

            $this->deleteJson("/api/v1/ticket-types/{$ticketType->ulid}")
                ->assertForbidden()
                ->assertJsonPath('errors.0.code', 'FORBIDDEN')
                ->assertJsonPath(
                    'errors.0.message',
                    'Ticket types cannot be changed for cancelled or completed events.'
                );

            $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id]);
        }
    }

    public function test_guest_cannot_delete_ticket_type(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());

        $this->deleteJson("/api/v1/ticket-types/{$ticketType->ulid}")->assertUnauthorized();
        $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id]);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_customer_and_organizer_cannot_delete_ticket_type(UserRole $role): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $ticketType = $this->makeTicketType($this->makeEvent(owner: $owner));
        $user = $role === UserRole::ORGANIZER ? $owner : $this->makeUser($role);
        $this->actingAs($user);

        $this->deleteJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'This action is unauthorized.');

        $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id]);
    }

    public function test_ticket_type_with_booking_items_cannot_be_deleted(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $bookingItem = $this->makeBookingItem($ticketType);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/ticket-types/{$ticketType->ulid}")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'TICKET_TYPE_HAS_BOOKINGS')
            ->assertJsonPath('errors.0.details.fields.ticket_type.0', 'Cannot delete a ticket type that has bookings.');

        $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id]);
        $this->assertDatabaseHas('booking_items', ['id' => $bookingItem->id, 'ticket_type_id' => $ticketType->id]);
    }

    public function test_missing_ticket_type_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson('/api/v1/ticket-types/01arz3ndektsv4rrffq69g5fav')->assertNotFound();
    }
}

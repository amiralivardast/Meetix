<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class EventBookingsTest extends BookingTestCase
{
    public function test_event_owner_can_view_bookings_with_customer_details(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(organizer: $organizer);
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]]);

        $this->actingAs($organizer)
            ->getJson("/api/v1/events/{$event->slug}/bookings")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.booking_number', $booking->booking_number)
            ->assertJsonPath('data.0.relationships.customer.id', $customer->id)
            ->assertJsonPath('data.0.relationships.customer.email', $customer->email);
    }

    public function test_admin_can_view_event_bookings(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson("/api/v1/events/{$event->slug}/bookings")
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public static function rolesThatCannotViewEventBookings(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'unrelated organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('rolesThatCannotViewEventBookings')]
    public function test_customer_and_unrelated_organizer_receive_403(UserRole $role): void
    {
        $event = $this->makeEvent();

        $this->actingAs($this->makeUser($role))
            ->getJson("/api/v1/events/{$event->slug}/bookings")
            ->assertForbidden();
    }

    public function test_guest_receives_401(): void
    {
        $event = $this->makeEvent();

        $this->getJson("/api/v1/events/{$event->slug}/bookings")
            ->assertUnauthorized();
    }

    public function test_missing_event_returns_404(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->getJson('/api/v1/events/missing-event/bookings')
            ->assertNotFound();
    }
}

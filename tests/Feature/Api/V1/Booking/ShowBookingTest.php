<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\UserRole;

class ShowBookingTest extends BookingTestCase
{
    public function test_customer_can_view_own_booking_by_public_booking_number(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($customer)
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertOk()
            ->assertJsonPath('data.booking_number', $booking->booking_number)
            ->assertJsonPath('data.relationships.event.slug', $event->slug)
            ->assertJsonPath('data.relationships.items.0.attributes.unit_price', 2500)
            ->assertJsonMissingPath('data.relationships.customer');
    }

    public function test_admin_can_view_a_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertOk()
            ->assertJsonPath('data.relationships.customer.email', $customer->email);
    }

    public function test_owner_organizer_can_view_booking_for_their_event(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(organizer: $organizer);
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($organizer)
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertOk()
            ->assertJsonPath('data.relationships.customer.email', $customer->email);
    }

    public function test_another_customer_cannot_view_the_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $owner = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($owner, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertForbidden();
    }

    public function test_another_organizer_cannot_view_the_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($this->makeUser(UserRole::ORGANIZER))
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertForbidden();
    }

    public function test_guest_receives_401(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 1]]
        );

        $this->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertUnauthorized();
    }

    public function test_unknown_booking_number_returns_404(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->getJson('/api/v1/bookings/01J00000000000000000000000')
            ->assertNotFound();
    }

    public function test_booking_is_expired_when_its_details_are_requested_after_expiry(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking(
            $customer,
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->subSecond()
        );

        $this->actingAs($customer)
            ->getJson("/api/v1/bookings/{$booking->booking_number}")
            ->assertOk()
            ->assertJsonPath('data.attributes.status', BookingStatus::EXPIRED->value);

        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }
}

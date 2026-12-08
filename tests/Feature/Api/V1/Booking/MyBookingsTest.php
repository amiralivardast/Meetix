<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\UserRole;

class MyBookingsTest extends BookingTestCase
{
    public function test_customer_sees_only_their_own_paginated_bookings(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['capacity' => 50]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $otherCustomer = $this->makeUser(UserRole::CUSTOMER);
        $ownBooking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $otherBooking = $this->makeBooking($otherCustomer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        for ($index = 0; $index < 15; $index++) {
            $this->makeBooking($customer, $event, [[
                'ticket_type' => $ticketType,
                'quantity' => 1,
            ]]);
        }

        $this->actingAs($customer)
            ->getJson('/api/v1/my-bookings')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonMissing(['booking_number' => $otherBooking->booking_number]);

        $this->assertNotNull($ownBooking->fresh());
    }

    public function test_customer_with_no_bookings_receives_an_empty_data_array(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->getJson('/api/v1/my-bookings')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    public function test_listing_expires_old_pending_bookings_and_releases_capacity(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking(
            $customer,
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 3]],
            expiresAt: now()->subSecond()
        );

        $this->actingAs($customer)
            ->getJson('/api/v1/my-bookings')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.status', BookingStatus::EXPIRED->value);

        $this->assertSame(BookingStatus::EXPIRED, $booking->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_listing_cancels_pending_bookings_for_all_customers_when_event_has_ended(): void
    {
        $this->travelTo(now()->startOfSecond());
        $event = $this->makeEvent(attributes: [
            'start_at' => now()->subHours(2),
            'end_at' => now()->subSecond(),
        ]);
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $firstCustomer = $this->makeUser(UserRole::CUSTOMER);
        $secondCustomer = $this->makeUser(UserRole::CUSTOMER);
        $firstBooking = $this->makeBooking($firstCustomer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]]);
        $secondBooking = $this->makeBooking($secondCustomer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($firstCustomer)
            ->getJson('/api/v1/my-bookings')
            ->assertOk()
            ->assertJsonPath('data.0.attributes.status', BookingStatus::CANCELLED->value);

        $this->assertSame(BookingStatus::CANCELLED, $firstBooking->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $secondBooking->fresh()->status);
        $this->assertNotNull($firstBooking->fresh()->cancelled_at);
        $this->assertNotNull($secondBooking->fresh()->cancelled_at);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_guest_receives_401(): void
    {
        $this->getJson('/api/v1/my-bookings')->assertUnauthorized();
    }
}

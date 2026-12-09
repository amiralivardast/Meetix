<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use Illuminate\Support\Carbon;

class ExpirePendingBookingsTest extends BookingTestCase
{
    public function test_expiration_command_marks_booking_expired_and_releases_all_ticket_types(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent();
        $firstTicket = $this->makeTicketType($event, ['name' => 'General', 'reserved_quantity' => 0]);
        $secondTicket = $this->makeTicketType($event, ['name' => 'Balcony', 'reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [
                ['ticket_type' => $firstTicket, 'quantity' => 2],
                ['ticket_type' => $secondTicket, 'quantity' => 3],
            ],
            expiresAt: now()
        );
        $payment = $this->makePendingPayment($booking);

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame(BookingStatus::EXPIRED, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
        $this->assertSame(
            'Booking expired before payment was completed.',
            $payment->fresh()->failure_reason
        );
        $this->assertSame(0, $firstTicket->fresh()->reserved_quantity);
        $this->assertSame(0, $secondTicket->fresh()->reserved_quantity);
    }

    public function test_expiration_command_leaves_unexpired_booking_and_its_inventory_unchanged(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->addSecond()
        );

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_ended_event_cancels_every_pending_booking_and_releases_inventory(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent(attributes: [
            'start_at' => now()->subHours(2),
            'end_at' => now(),
        ]);
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $first = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->addHour()
        );
        $firstPayment = $this->makePendingPayment($first);
        $second = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 1]],
            expiresAt: now()->addHours(2)
        );
        $secondPayment = $this->makePendingPayment($second);
        $confirmed = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 4]],
            status: BookingStatus::CONFIRMED
        );

        $this->artisan('bookings:expire')->assertSuccessful();

        foreach ([$first, $second] as $booking) {
            $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);
            $this->assertNotNull($booking->fresh()->cancelled_at);
        }
        $this->assertSame(PaymentStatus::FAILED, $firstPayment->fresh()->status);
        $this->assertSame(PaymentStatus::FAILED, $secondPayment->fresh()->status);
        $this->assertSame(BookingStatus::CONFIRMED, $confirmed->fresh()->status);
        $this->assertSame(4, $ticketType->fresh()->reserved_quantity);
    }

    public function test_sales_end_does_not_cancel_existing_pending_booking(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent(attributes: [
            'start_at' => now()->addDay(),
            'end_at' => now()->addDay()->addHours(3),
        ]);
        $ticketType = $this->makeTicketType($event, [
            'sales_end_at' => now()->subSecond(),
            'reserved_quantity' => 0,
        ]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->addMinutes(10)
        );

        $this->artisan('bookings:expire')->assertSuccessful();

        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }
}

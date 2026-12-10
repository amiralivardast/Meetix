<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use Illuminate\Support\Carbon;

class CancelEventWithBookingsTest extends BookingTestCase
{
    public function test_cancelling_event_before_start_cancels_pending_bookings_and_releases_capacity(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 3]]
        );
        $payment = $this->makePendingPayment($booking);
        $confirmedBooking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            status: BookingStatus::CONFIRMED
        );

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->deleteJson("/api/v1/events/{$event->slug}")
            ->assertOk();

        $this->assertSame(EventStatus::CANCELLED, $event->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
        $this->assertSame(
            'Event was cancelled before payment was completed.',
            $payment->fresh()->failure_reason
        );
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertSame(BookingStatus::CONFIRMED, $confirmedBooking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_event_cannot_be_cancelled_at_or_after_start_and_bookings_remain_unchanged(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent(attributes: [
            'start_at' => now(),
            'end_at' => now()->addHours(2),
        ]);
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]]
        );

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->deleteJson("/api/v1/events/{$event->slug}")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_CANCELLABLE');

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_started_event_cannot_be_cancelled_by_its_organizer_either(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(organizer: $organizer, attributes: [
            'start_at' => now()->subSecond(),
            'end_at' => now()->addHours(2),
        ]);

        $this->actingAs($organizer)
            ->deleteJson("/api/v1/events/{$event->slug}")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_CANCELLABLE');

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
    }
}

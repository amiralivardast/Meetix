<?php

namespace App\Actions\V1\Event;

use App\Actions\V1\Booking\FailPendingPayments;
use App\Actions\V1\Booking\ReleaseBookingInventory;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;

class CancelPendingBookings
{
    public function __construct(
        private readonly ReleaseBookingInventory $releaseInventory,
        private readonly FailPendingPayments $failPendingPayments
    ) {}

    public function execute(Event $event): int
    {
        $bookings = Booking::query()
            ->where('event_id', $event->id)
            ->where('status', BookingStatus::PENDING)
            ->orderBy('id')
            ->lockForUpdate()
            ->with('items')
            ->get();

        foreach ($bookings as $booking) {
            $this->releaseInventory->execute($booking);
            $this->failPendingPayments->execute(
                $booking,
                $event->end_at->lessThanOrEqualTo(now())
                    ? 'Event ended before payment was completed.'
                    : 'Event was cancelled before payment was completed.'
            );
            $booking->update([
                'status' => BookingStatus::CANCELLED,
                'cancelled_at' => now(),
            ]);
        }

        return $bookings->count();
    }
}

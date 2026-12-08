<?php

namespace App\Actions\V1\Event;

use App\Actions\V1\Booking\ReleaseBookingInventory;
use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;

class CancelPendingBookings
{
    public function __construct(
        private readonly ReleaseBookingInventory $releaseInventory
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
            $booking->update([
                'status' => BookingStatus::CANCELLED,
                'cancelled_at' => now(),
            ]);
        }

        return $bookings->count();
    }
}

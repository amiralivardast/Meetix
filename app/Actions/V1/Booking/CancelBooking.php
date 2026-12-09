<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelBooking
{
    public function __construct(
        private readonly ReleaseBookingInventory $releaseInventory,
        private readonly FailPendingPayments $failPendingPayments
    ) {}

    public function execute(Booking $booking): Booking
    {
        return DB::transaction(function () use ($booking) {
            Event::query()->lockForUpdate()->findOrFail($booking->event_id);

            $booking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($booking->status !== BookingStatus::PENDING) {
                throw ValidationException::withMessages([
                    'booking' => ['Only pending bookings can be cancelled.'],
                ]);
            }

            if ($booking->expires_at?->lessThanOrEqualTo(now())) {
                $this->releaseInventory->execute($booking);
                $this->failPendingPayments->execute(
                    $booking,
                    'Booking expired before payment was completed.'
                );
                $booking->update(['status' => BookingStatus::EXPIRED]);

                return $booking->refresh()->load(['event', 'items.ticketType']);
            }

            $this->releaseInventory->execute($booking);
            $this->failPendingPayments->execute(
                $booking,
                'Booking was cancelled before payment was completed.'
            );
            $booking->update([
                'status' => BookingStatus::CANCELLED,
                'cancelled_at' => now(),
            ]);

            return $booking->refresh()->load(['event', 'items.ticketType']);
        }, 3);
    }
}

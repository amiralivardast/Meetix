<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Support\Facades\DB;

class ExpirePendingBookings
{
    public function __construct(
        private readonly ReleaseBookingInventory $releaseInventory,
        private readonly FailPendingPayments $failPendingPayments
    ) {}

    public function execute(?int $eventId = null, ?int $userId = null): int
    {
        $eventIds = Booking::query()
            ->where('status', BookingStatus::PENDING)
            ->when($eventId !== null, fn ($query) => $query->where('event_id', $eventId))
            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId))
            ->where(function ($query) {
                $query->where(function ($query) {
                    $query->whereNotNull('expires_at')
                        ->where('expires_at', '<=', now());
                })->orWhereHas('event', fn ($query) => $query->where('end_at', '<=', now()));
            })
            ->distinct()
            ->pluck('event_id');

        $expiredCount = 0;

        foreach ($eventIds as $candidateEventId) {
            $expiredCount += DB::transaction(function () use ($candidateEventId, $userId) {
                $event = Event::query()->lockForUpdate()->find($candidateEventId);

                if (! $event) {
                    return 0;
                }

                $eventHasEnded = $event->end_at->lessThanOrEqualTo(now());

                $bookings = Booking::query()
                    ->where('event_id', $candidateEventId)
                    ->where('status', BookingStatus::PENDING)
                    ->when(! $eventHasEnded, function ($query) use ($userId) {
                        $query->whereNotNull('expires_at')
                            ->where('expires_at', '<=', now())
                            ->when($userId !== null, fn ($query) => $query->where('user_id', $userId));
                    })
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->with('items')
                    ->get();

                foreach ($bookings as $booking) {
                    $this->releaseInventory->execute($booking);
                    $this->failPendingPayments->execute(
                        $booking,
                        $eventHasEnded
                            ? 'Event ended before payment was completed.'
                            : 'Booking expired before payment was completed.'
                    );

                    $booking->update($eventHasEnded
                        ? [
                            'status' => BookingStatus::CANCELLED,
                            'cancelled_at' => now(),
                        ]
                        : ['status' => BookingStatus::EXPIRED]);
                }

                return $bookings->count();
            }, 3);
        }

        return $expiredCount;
    }
}

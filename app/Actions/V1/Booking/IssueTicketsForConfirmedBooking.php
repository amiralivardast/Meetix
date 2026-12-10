<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\TicketStatus;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Event;
use App\Models\Ticket;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;

class IssueTicketsForConfirmedBooking
{
    /**
     * Issue one ticket per reserved seat. Repeated calls return the existing tickets.
     *
     * @return Collection<int, Ticket>
     */
    public function execute(Booking $booking): Collection
    {
        return DB::transaction(function () use ($booking) {
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($booking->event_id);

            $booking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->with('user')
                ->firstOrFail();

            if ($booking->status !== BookingStatus::CONFIRMED) {
                throw new ApiErrorException(ApiErrorCode::BOOKING_NOT_CONFIRMED);
            }
            if (! $booking->user?->hasVerifiedContact()) {
                throw new ApiErrorException(
                    ApiErrorCode::CONTACT_NOT_VERIFIED,
                    'Verify your email address or phone number before ticket issuance.'
                );
            }

            $items = BookingItem::query()
                ->where('booking_id', $booking->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($items->isEmpty()) {
                throw new LogicException('A confirmed booking must contain at least one item.');
            }

            foreach ($items as $item) {
                $existingTickets = $item->tickets()
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($existingTickets->count() > $item->quantity) {
                    throw new LogicException('The booking contains more tickets than reserved seats.');
                }

                if (
                    $existingTickets->count() < $item->quantity &&
                    (
                        $event->status !== EventStatus::PUBLISHED ||
                        $event->end_at->lessThanOrEqualTo(now())
                    )
                ) {
                    throw new ApiErrorException(ApiErrorCode::EVENT_NOT_AVAILABLE_FOR_TICKET_ISSUANCE);
                }

                for ($number = $existingTickets->count(); $number < $item->quantity; $number++) {
                    $ticket = $item->tickets()->make([
                        'attendee_name' => $booking->user?->name,
                        'attendee_email' => $booking->user?->email,
                    ]);
                    $ticket->ticket_code = strtoupper((string) Str::ulid());
                    $ticket->status = TicketStatus::ACTIVE;
                    $ticket->save();
                }
            }

            return Ticket::query()
                ->whereIn('booking_item_id', $items->modelKeys())
                ->with(['bookingItem.booking.event', 'bookingItem.ticketType'])
                ->orderBy('id')
                ->get();
        }, 3);
    }
}

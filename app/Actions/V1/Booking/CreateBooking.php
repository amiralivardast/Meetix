<?php

namespace App\Actions\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Models\Booking;
use App\Models\Event;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateBooking
{
    public function __construct(
        private readonly ExpirePendingBookings $expirePendingBookings
    ) {}

    public function execute(User $user, Event $event, array $data): Booking
    {
        if (! $user->hasVerifiedContact()) {
            throw ApiErrorException::forField(ApiErrorCode::CONTACT_NOT_VERIFIED, 'contact');
        }

        $this->expirePendingBookings->execute($event->id);

        return DB::transaction(function () use ($user, $event, $data) {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $now = now();

            if (
                $event->status !== EventStatus::PUBLISHED ||
                $event->start_at->lessThanOrEqualTo($now)
            ) {
                throw ApiErrorException::forField(ApiErrorCode::EVENT_NOT_BOOKABLE, 'event');
            }

            $hasPendingBooking = Booking::query()
                ->where('user_id', $user->id)
                ->where('event_id', $event->id)
                ->where('status', BookingStatus::PENDING)
                ->exists();

            if ($hasPendingBooking) {
                throw new ApiErrorException(ApiErrorCode::PENDING_BOOKING_EXISTS);
            }

            $items = collect($data['items'] ?? []);
            $ticketTypeUlids = $items->pluck('ticket_type_ulid')->all();

            if (count($ticketTypeUlids) !== count(array_unique($ticketTypeUlids))) {
                throw ApiErrorException::forField(
                    ApiErrorCode::VALIDATION_FAILED,
                    'items',
                    'A ticket type can only appear once in a booking.'
                );
            }

            $ticketTypes = $event->ticketTypes()
                ->whereIn('ulid', $ticketTypeUlids)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('ulid');

            if ($ticketTypes->count() !== count($ticketTypeUlids)) {
                throw ApiErrorException::forField(ApiErrorCode::TICKET_TYPES_UNAVAILABLE, 'items');
            }

            $totalAmount = 0;
            $bookingItems = [];

            foreach ($items as $item) {
                /** @var TicketType $ticketType */
                $ticketType = $ticketTypes->get($item['ticket_type_ulid']);
                $quantity = (int) $item['quantity'];

                if (
                    ! $ticketType->is_active ||
                    $ticketType->sales_start_at->isFuture() ||
                    $ticketType->sales_end_at->lessThanOrEqualTo($now)
                ) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::TICKET_TYPE_NOT_ON_SALE,
                        'items',
                        "Ticket type '{$ticketType->name}' is not currently on sale."
                    );
                }

                $availableQuantity = $ticketType->capacity - $ticketType->reserved_quantity;

                if ($quantity > $availableQuantity) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::INSUFFICIENT_TICKET_INVENTORY,
                        'items',
                        "There are not enough tickets available for '{$ticketType->name}'."
                    );
                }

                if (
                    $ticketType->price > 0 &&
                    $quantity > intdiv(PHP_INT_MAX, $ticketType->price)
                ) {
                    throw ApiErrorException::forField(ApiErrorCode::BOOKING_AMOUNT_LIMIT_EXCEEDED, 'items');
                }

                $subtotal = $ticketType->price * $quantity;

                if ($subtotal > PHP_INT_MAX - $totalAmount) {
                    throw ApiErrorException::forField(ApiErrorCode::BOOKING_AMOUNT_LIMIT_EXCEEDED, 'items');
                }

                $totalAmount += $subtotal;
                $bookingItems[] = [
                    'ticket_type_id' => $ticketType->id,
                    'quantity' => $quantity,
                    'unit_price' => $ticketType->price,
                    'subtotal' => $subtotal,
                ];
            }

            $booking = Booking::query()->create([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'booking_number' => strtoupper((string) Str::ulid()),
                'total_amount' => $totalAmount,
                'status' => BookingStatus::PENDING,
                'expires_at' => $now->copy()->addMinutes(15),
            ]);

            foreach ($bookingItems as $item) {
                $booking->items()->create($item);
                $ticketTypes->firstWhere('id', $item['ticket_type_id'])
                    ->increment('reserved_quantity', $item['quantity']);
            }

            return $booking->load(['event', 'items.ticketType']);
        }, 3);
    }
}

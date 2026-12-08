<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Booking\CancelBooking;
use App\Actions\V1\Booking\CreateBooking;
use App\Actions\V1\Booking\ExpirePendingBookings;
use App\Enums\BookingStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Booking\StoreBookingRequest;
use App\Http\Resources\Api\V1\BookingResource;
use App\Models\Booking;
use App\Models\Event;
use Illuminate\Http\Request;

class BookingController extends Controller
{
    public function store(
        StoreBookingRequest $request,
        Event $event,
        CreateBooking $action
    ) {
        $booking = $action->execute(
            $request->user(),
            $event,
            $request->validated()
        );

        return (new BookingResource($booking))
            ->response()
            ->setStatusCode(201);
    }

    public function myBookings(
        Request $request,
        ExpirePendingBookings $expirePendingBookings
    ) {
        $expirePendingBookings->execute(userId: $request->user()->id);

        $bookings = $request->user()
            ->bookings()
            ->with(['event', 'items.ticketType'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return BookingResource::collection($bookings);
    }

    public function eventBookings(
        Event $event,
        ExpirePendingBookings $expirePendingBookings
    ) {
        $this->authorize('viewBookings', [Booking::class, $event]);

        $expirePendingBookings->execute(eventId: $event->id);

        $bookings = $event->bookings()
            ->with(['user', 'event', 'items.ticketType'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return BookingResource::collection($bookings);
    }

    public function show(
        Booking $booking,
        Request $request,
        ExpirePendingBookings $expirePendingBookings
    ) {
        $this->authorize('view', $booking);

        $expirePendingBookings->execute(eventId: $booking->event_id);
        $booking->refresh()->load(['event', 'items.ticketType']);

        if ($request->user()->role !== UserRole::CUSTOMER) {
            $booking->load('user');
        }

        return new BookingResource($booking);
    }

    public function cancel(
        Booking $booking,
        CancelBooking $action,
        ExpirePendingBookings $expirePendingBookings
    ) {
        $this->authorize('cancel', $booking);

        $expirePendingBookings->execute(eventId: $booking->event_id);
        $booking->refresh()->load(['event', 'items.ticketType']);

        if ($booking->status !== BookingStatus::PENDING) {
            $message = match ($booking->status) {
                BookingStatus::EXPIRED => 'This booking has expired and cannot be cancelled.',
                BookingStatus::CANCELLED => 'This booking is no longer active.',
                default => 'Only pending bookings can be cancelled.',
            };

            return response()->json([
                'message' => $message,
                'data' => new BookingResource($booking),
            ], 409);
        }

        $booking = $action->execute($booking);

        if ($booking->status === BookingStatus::EXPIRED) {
            return response()->json([
                'message' => 'This booking has expired and cannot be cancelled.',
                'data' => new BookingResource($booking),
            ], 409);
        }

        return response()->json([
            'message' => 'Booking cancelled successfully.',
            'data' => new BookingResource($booking),
        ]);
    }
}

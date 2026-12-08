<?php

namespace Tests\Feature\Api\V1\Ticket;

use App\Enums\BookingStatus;
use App\Enums\TicketStatus;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\Feature\Api\V1\Booking\BookingTestCase;

abstract class TicketTestCase extends BookingTestCase
{
    protected function makeIssuedTicket(
        User $customer,
        ?User $organizer = null,
        TicketStatus $status = TicketStatus::ACTIVE
    ): array {
        $event = $this->makeEvent(organizer: $organizer);
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], BookingStatus::CONFIRMED);
        $item = $booking->items()->firstOrFail();
        $ticket = $item->tickets()->make([
            'attendee_name' => $customer->name,
            'attendee_email' => $customer->email,
        ]);
        $ticket->forceFill([
            'ticket_code' => strtoupper((string) Str::ulid()),
            'status' => $status,
        ])->save();

        return compact('event', 'ticketType', 'booking', 'item', 'ticket');
    }

    protected function makeTicket($bookingItem, User $customer, string $code, TicketStatus $status): Ticket
    {
        $ticket = $bookingItem->tickets()->make([
            'attendee_name' => $customer->name,
            'attendee_email' => $customer->email,
        ]);
        $ticket->forceFill([
            'ticket_code' => $code,
            'status' => $status,
        ])->save();

        return $ticket;
    }
}

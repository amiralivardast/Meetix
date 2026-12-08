<?php

namespace App\Actions\V1\Event;

use App\Enums\TicketStatus;
use App\Models\Event;
use App\Models\Ticket;

class CancelActiveEventTickets
{
    public function execute(Event $event): int
    {
        return Ticket::query()
            ->where('status', TicketStatus::ACTIVE->value)
            ->whereHas('bookingItem.booking', fn ($query) => $query
                ->where('event_id', $event->id))
            ->update(['status' => TicketStatus::CANCELLED->value]);
    }
}

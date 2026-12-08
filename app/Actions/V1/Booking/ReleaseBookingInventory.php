<?php

namespace App\Actions\V1\Booking;

use App\Models\Booking;
use App\Models\TicketType;
use LogicException;

class ReleaseBookingInventory
{
    public function execute(Booking $booking): void
    {
        $quantities = $booking->items()
            ->selectRaw('ticket_type_id, SUM(quantity) as quantity')
            ->groupBy('ticket_type_id')
            ->orderBy('ticket_type_id')
            ->get();

        $ticketTypes = TicketType::query()
            ->whereIn('id', $quantities->pluck('ticket_type_id'))
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($quantities as $item) {
            $ticketType = $ticketTypes->get($item->ticket_type_id);

            if (! $ticketType || $ticketType->reserved_quantity < $item->quantity) {
                throw new LogicException('Booking inventory is inconsistent.');
            }

            $ticketType->decrement('reserved_quantity', $item->quantity);
        }
    }
}

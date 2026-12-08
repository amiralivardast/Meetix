<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\TicketResource;
use App\Models\Ticket;
use Illuminate\Http\Request;

class TicketController extends Controller
{
    public function myTickets(Request $request)
    {
        $this->authorize('viewAny', Ticket::class);

        $tickets = Ticket::query()
            ->whereHas('bookingItem.booking', fn ($query) => $query
                ->where('user_id', $request->user()->id))
            ->with(['bookingItem.booking.event', 'bookingItem.ticketType'])
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        return TicketResource::collection($tickets);
    }

    public function show(Ticket $ticket): TicketResource
    {
        $this->authorize('view', $ticket);

        return new TicketResource(
            $ticket->load(['bookingItem.booking.event', 'bookingItem.ticketType'])
        );
    }
}

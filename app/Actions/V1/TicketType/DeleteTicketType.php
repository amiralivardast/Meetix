<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteTicketType
{
    public function __construct(
        private readonly EnsureEventAllowsTicketTypeChanges $ensureEventAllowsChanges
    ) {}

    public function execute(TicketType $ticketType): void
    {
        DB::transaction(function () use ($ticketType) {
            $event = Event::query()->lockForUpdate()->findOrFail($ticketType->event_id);
            $this->ensureEventAllowsChanges->execute($event);

            $ticketType = TicketType::query()
                ->whereKey($ticketType->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($ticketType->bookingItems()->exists()) {
                throw ValidationException::withMessages([
                    'ticket_type' => [
                        'Cannot delete a ticket type that has bookings.',
                    ],
                ]);
            }

            $ticketType->delete();
        });
    }
}

<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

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
                throw ApiErrorException::forField(ApiErrorCode::TICKET_TYPE_HAS_BOOKINGS, 'ticket_type');
            }

            $ticketType->delete();
        });
    }
}

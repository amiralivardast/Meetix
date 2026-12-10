<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class UpdateTicketType
{
    public function __construct(
        private readonly EnsureEventAllowsTicketTypeChanges $ensureEventAllowsChanges
    ) {}

    public function execute(
        TicketType $ticketType,
        array $data
    ): TicketType {
        return DB::transaction(function () use ($ticketType, $data) {
            $event = Event::query()->lockForUpdate()->findOrFail($ticketType->event_id);
            $this->ensureEventAllowsChanges->execute($event);

            $ticketType = TicketType::query()
                ->whereKey($ticketType->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                isset($data['capacity']) &&
                $data['capacity'] < $ticketType->reserved_quantity
            ) {
                throw ApiErrorException::forField(ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED, 'capacity');
            }

            $ticketType->update($data);

            return $ticketType->refresh();
        });
    }
}

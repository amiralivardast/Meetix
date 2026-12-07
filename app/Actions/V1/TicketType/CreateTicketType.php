<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;

class CreateTicketType
{
    public function __construct(
        private readonly EnsureEventAllowsTicketTypeChanges $ensureEventAllowsChanges
    ) {}

    public function execute(
        Event $event,
        array $data
    ): TicketType {
        return DB::transaction(function () use ($event, $data) {
            $event = Event::query()->lockForUpdate()->findOrFail($event->id);
            $this->ensureEventAllowsChanges->execute($event);

            return $event->ticketTypes()->create($data);
        });
    }
}

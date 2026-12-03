<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;

class CreateTicketType
{
    public function execute(
        Event $event,
        array $data
    ): TicketType {
        return $event->ticketTypes()->create($data);
    }
}
<?php

namespace App\Actions\V1\TicketType;

use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Validation\ValidationException;

class EnsureEventAllowsTicketTypeChanges
{
    public function execute(Event $event): void
    {
        if (in_array($event->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true)) {
            throw ValidationException::withMessages([
                'event' => [
                    'Ticket types cannot be changed for cancelled or completed events.',
                ],
            ]);
        }
    }
}

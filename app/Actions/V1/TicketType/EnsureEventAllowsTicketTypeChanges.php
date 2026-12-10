<?php

namespace App\Actions\V1\TicketType;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class EnsureEventAllowsTicketTypeChanges
{
    public function execute(Event $event): void
    {
        if (in_array($event->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true)) {
            throw ApiErrorException::forField(ApiErrorCode::TICKET_TYPE_CHANGES_NOT_ALLOWED, 'event');
        }
    }
}

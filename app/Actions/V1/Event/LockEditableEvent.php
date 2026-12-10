<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class LockEditableEvent
{
    public function execute(Event $event): Event
    {
        $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->getKey());

        if (in_array($lockedEvent->status, [EventStatus::CANCELLED, EventStatus::COMPLETED], true)) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_NOT_EDITABLE, 'event');
        }

        return $lockedEvent;
    }
}

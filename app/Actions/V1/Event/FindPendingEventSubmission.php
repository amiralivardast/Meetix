<?php

namespace App\Actions\V1\Event;

use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventSubmission;

class FindPendingEventSubmission
{
    public function execute(Event $event): ?EventSubmission
    {
        return $event->submissions()
            ->where('status', EventSubmissionStatus::PENDING)
            ->lockForUpdate()
            ->first();
    }
}

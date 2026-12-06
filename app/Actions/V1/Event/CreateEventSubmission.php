<?php

namespace App\Actions\V1\Event;

use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;

class CreateEventSubmission
{
    public function execute(
        Event $event,
        User $submitter,
        array $snapshot
    ): EventSubmission {
        $submission = EventSubmission::create([
            'event_id' => $event->id,
            'submitted_by' => $submitter->id,
            'type' => EventSubmissionType::CREATE,
            'status' => EventSubmissionStatus::PENDING,
            'snapshot' => $snapshot,
            'submitted_at' => now(),
        ]);

        return $submission->setRelation('event', $event);
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;

class UpdateEventSubmission
{
    public function execute(
        Event $event,
        User $submitter,
        EventSubmissionType $type,
        array $snapshot,
        ?EventSubmission $pendingSubmission = null
    ): EventSubmission {
        if ($pendingSubmission) {
            $pendingSubmission->update([
                'snapshot' => $snapshot,
                'submitted_at' => now(),
            ]);

            return $pendingSubmission->refresh();
        }

        return EventSubmission::create([
            'event_id' => $event->id,
            'submitted_by' => $submitter->id,
            'type' => $type,
            'status' => EventSubmissionStatus::PENDING,
            'snapshot' => $snapshot,
            'submitted_at' => now(),
        ]);
    }
}

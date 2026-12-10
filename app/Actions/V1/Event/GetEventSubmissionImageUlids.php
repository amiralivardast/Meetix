<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventSubmission;

class GetEventSubmissionImageUlids
{
    /**
     * @return array<string>
     */
    public function execute(EventSubmission $submission, Event $event): array
    {
        return $submission->snapshot['images']
            ?? $event->publishedImages()->pluck('ulid')->all();
    }
}

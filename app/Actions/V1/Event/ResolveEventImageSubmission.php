<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;

class ResolveEventImageSubmission
{
    public function __construct(private readonly SubmitEventUpdateForReview $submitForReview) {}

    public function execute(User $user, Event $event, ?EventSubmission $submission = null): EventSubmission
    {
        return $submission ?? $this->submitForReview->execute($user, $event, [], null);
    }
}

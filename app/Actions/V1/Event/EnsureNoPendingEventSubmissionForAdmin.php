<?php

namespace App\Actions\V1\Event;

use App\Models\EventSubmission;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class EnsureNoPendingEventSubmissionForAdmin
{
    public function execute(?EventSubmission $submission): void
    {
        if ($submission !== null) {
            throw ApiErrorException::forField(
                ApiErrorCode::PENDING_SUBMISSION_MUST_BE_RESOLVED,
                'event'
            );
        }
    }
}

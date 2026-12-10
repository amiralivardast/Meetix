<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Carbon;

class EnsureEventSubmissionReviewable
{
    public function execute(
        EventSubmission $submission,
        Event $event,
        User $admin,
        bool $approved
    ): void {
        if ($approved && $submission->submitted_by === $admin->id) {
            throw new ApiErrorException(ApiErrorCode::EVENT_SELF_APPROVAL_FORBIDDEN);
        }

        if ($submission->status !== EventSubmissionStatus::PENDING) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, 'submission');
        }

        if ($approved && in_array($event->status, [EventStatus::CANCELLED, EventStatus::COMPLETED], true)) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, 'event');
        }

        if (! $approved) {
            return;
        }

        $now = now();
        $proposedStartAt = Carbon::parse($submission->snapshot['start_at'] ?? $event->start_at);
        $proposedEndAt = Carbon::parse($submission->snapshot['end_at'] ?? $event->end_at);

        if ($proposedStartAt->lessThanOrEqualTo($now) || $proposedEndAt->lessThanOrEqualTo($now)) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_SUBMISSION_NOT_ACTIONABLE, 'event');
        }
    }
}

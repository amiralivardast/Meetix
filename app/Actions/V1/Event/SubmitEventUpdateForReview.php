<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class SubmitEventUpdateForReview
{
    public function __construct(
        private readonly BuildEventSubmissionSnapshot $buildSnapshot,
        private readonly UpdateEventSubmission $updateSubmission,
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive
    ) {}

    public function execute(
        User $user,
        Event $event,
        array $data,
        ?array $ticketTypes
    ): EventSubmission {
        if (isset($data['category_id'])) {
            $this->ensureCategoryIsActive->execute((int) $data['category_id']);
        }

        $pendingSubmission = $event->submissions()
            ->where('status', EventSubmissionStatus::PENDING)
            ->lockForUpdate()
            ->first();

        if ($event->status === EventStatus::PENDING) {
            return $this->updatePendingCreateSubmission(
                $user,
                $event,
                $data,
                $ticketTypes,
                $pendingSubmission
            );
        }

        if ($pendingSubmission) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_ALREADY_HAS_PENDING_SUBMISSION, 'event');
        }

        $previousSnapshot = $event->status === EventStatus::REJECTED
            ? $this->latestRejectedCreateSnapshot($event)
            : null;

        $snapshot = $this->buildSnapshot->execute(
            $event,
            $data,
            $ticketTypes,
            $previousSnapshot
        );

        $type = $event->status === EventStatus::PUBLISHED
            ? EventSubmissionType::UPDATE
            : EventSubmissionType::CREATE;

        return $this->updateSubmission->execute(
            $event,
            $user,
            $type,
            $snapshot
        );
    }

    private function updatePendingCreateSubmission(
        User $user,
        Event $event,
        array $data,
        ?array $ticketTypes,
        ?EventSubmission $pendingSubmission
    ): EventSubmission {
        if (
            ! $pendingSubmission ||
            $pendingSubmission->type !== EventSubmissionType::CREATE
        ) {
            throw ApiErrorException::forField(
                ApiErrorCode::PENDING_EVENT_SUBMISSION_NOT_FOUND,
                'event'
            );
        }

        $snapshot = $this->buildSnapshot->execute(
            $event,
            $data,
            $ticketTypes,
            $pendingSubmission->snapshot
        );

        return $this->updateSubmission->execute(
            $event,
            $user,
            EventSubmissionType::CREATE,
            $snapshot,
            $pendingSubmission
        );
    }

    private function latestRejectedCreateSnapshot(Event $event): ?array
    {
        return $event->submissions()
            ->where('type', EventSubmissionType::CREATE)
            ->where('status', EventSubmissionStatus::REJECTED)
            ->latest('submitted_at')
            ->first()
            ?->snapshot;
    }
}

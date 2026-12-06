<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class SubmitEventUpdateForReview
{
    public function __construct(
        private readonly BuildEventSubmissionSnapshot $buildSnapshot,
        private readonly UpdateEventSubmission $updateSubmission
    ) {}

    public function execute(
        User $user,
        Event $event,
        array $data,
        ?array $ticketTypes
    ): EventSubmission {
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
            throw ValidationException::withMessages([
                'event' => ['This event already has a pending submission.'],
            ]);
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
            throw ValidationException::withMessages([
                'event' => ['The pending event submission was not found.'],
            ]);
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

<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewEvent
{
    public function __construct(
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly GenerateUniqueEventSlug $generateSlug,
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive
    ) {}

    public function execute(
        EventSubmission $submission,
        User $admin,
        bool $approved,
        ?string $rejectionReason = null
    ): EventSubmission {
        return DB::transaction(function () use (
            $submission,
            $admin,
            $approved,
            $rejectionReason
        ) {
            // Lock in the same order as event updates and cancellations:
            // event first, then its submission rows.
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($submission->event_id);

            $submission = EventSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            if ($approved && $submission->submitted_by === $admin->id) {
                throw new AuthorizationException('You cannot approve your own event submission.');
            }

            if ($submission->status === EventSubmissionStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'submission' => ['This submission was cancelled with its event.'],
                ]);
            }

            if ($submission->status !== EventSubmissionStatus::PENDING) {
                throw ValidationException::withMessages([
                    'submission' => ['This submission has already been reviewed.'],
                ]);
            }

            if ($approved && $event->status === EventStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'event' => ['A cancelled event cannot be approved.'],
                ]);
            }

            if ($approved && $event->status === EventStatus::COMPLETED) {
                throw ValidationException::withMessages([
                    'event' => ['A completed event cannot be updated.'],
                ]);
            }

            $approvalTime = now();

            if (
                $approved && (
                    $event->start_at->lessThanOrEqualTo($approvalTime) ||
                    $event->end_at->lessThanOrEqualTo($approvalTime)
                )
            ) {
                throw ValidationException::withMessages([
                    'event' => ['An event cannot be approved after it has started or ended.'],
                ]);
            }

            if ($approved) {
                $this->applySnapshot($event, $submission->snapshot);

                $event->status = EventStatus::PUBLISHED;
                $event->approved_by = $admin->id;
                $event->approved_at = now();
                $event->rejection_reason = null;
                $event->save();

                $submission->status = EventSubmissionStatus::APPROVED;
                $submission->rejection_reason = null;
            } else {
                $submission->status = EventSubmissionStatus::REJECTED;
                $submission->rejection_reason = $rejectionReason;

                if (
                    $submission->type === EventSubmissionType::CREATE &&
                    $event->status !== EventStatus::CANCELLED
                ) {
                    $event->status = EventStatus::REJECTED;
                    $event->rejection_reason = $rejectionReason;
                    $event->save();
                }
            }

            $submission->reviewed_by = $admin->id;
            $submission->reviewed_at = now();
            $submission->save();

            return $submission->refresh()->load([
                'event',
                'submitter',
                'reviewer',
            ]);
        });
    }

    private function applySnapshot(Event $event, array $snapshot): void
    {
        $this->ensureCategoryIsActive->execute((int) $snapshot['category_id']);

        $event->category_id = $snapshot['category_id'];
        $event->title = $snapshot['title'];
        $event->slug = $this->generateSlug->execute(
            $snapshot['slug'],
            $event
        );
        $event->description = $snapshot['description'];
        $event->location = $snapshot['location'];
        $event->start_at = $snapshot['start_at'];
        $event->end_at = $snapshot['end_at'];
        $event->save();

        $this->syncTicketTypes->execute(
            $event,
            $snapshot['ticket_types'] ?? []
        );
    }
}

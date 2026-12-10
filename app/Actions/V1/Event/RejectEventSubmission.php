<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;

class RejectEventSubmission
{
    /**
     * @return array<array{path: string, disk: string}>
     */
    public function execute(Event $event, EventSubmission $submission, ?string $rejectionReason): array
    {
        $submission->status = EventSubmissionStatus::REJECTED;
        $submission->rejection_reason = $rejectionReason;
        $pendingImages = $event->images()
            ->where('event_submission_id', $submission->getKey())
            ->lockForUpdate()
            ->get();
        $removedAssets = $pendingImages->map(fn ($image): array => [
            'path' => $image->path,
            'disk' => 'local',
        ])->all();
        $pendingImages->each->delete();
        $submission->snapshot = [
            ...$submission->snapshot,
            'images' => $event->publishedImages()->pluck('ulid')->all(),
        ];

        if (
            $submission->type === EventSubmissionType::CREATE
            && $event->status !== EventStatus::CANCELLED
        ) {
            $event->status = EventStatus::REJECTED;
            $event->rejection_reason = $rejectionReason;
            $event->save();
        }

        $submission->save();

        return $removedAssets;
    }
}

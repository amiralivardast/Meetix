<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReviewEvent
{
    public function __construct(
        private readonly EnsureEventSubmissionReviewable $ensureReviewable,
        private readonly ApplyEventSubmissionSnapshot $applySnapshot,
        private readonly RejectEventSubmission $rejectSubmission,
        private readonly CleanupEventSubmissionImageFiles $cleanupImageFiles
    ) {}

    public function execute(
        EventSubmission $submission,
        User $admin,
        bool $approved,
        ?string $rejectionReason = null
    ): EventSubmission {
        $publishedImagePaths = [];
        $removedImageAssets = [];

        try {
            $result = DB::transaction(function () use (
                $submission,
                $admin,
                $approved,
                $rejectionReason,
                &$publishedImagePaths,
                &$removedImageAssets
            ): EventSubmission {
                $event = Event::query()
                    ->lockForUpdate()
                    ->findOrFail($submission->event_id);
                $lockedSubmission = EventSubmission::query()
                    ->lockForUpdate()
                    ->findOrFail($submission->id);

                $this->ensureReviewable->execute($lockedSubmission, $event, $admin, $approved);

                if ($approved) {
                    $imageResult = $this->applySnapshot->execute(
                        $event,
                        $lockedSubmission,
                        $publishedImagePaths
                    );
                    $removedImageAssets = $imageResult['removed_assets'];
                    $event->status = EventStatus::PUBLISHED;
                    $event->approved_by = $admin->id;
                    $event->approved_at = now();
                    $event->rejection_reason = null;
                    $event->save();
                    $lockedSubmission->status = EventSubmissionStatus::APPROVED;
                    $lockedSubmission->rejection_reason = null;
                } else {
                    $removedImageAssets = $this->rejectSubmission->execute(
                        $event,
                        $lockedSubmission,
                        $rejectionReason
                    );
                }

                $lockedSubmission->reviewed_by = $admin->id;
                $lockedSubmission->reviewed_at = now();
                $lockedSubmission->save();

                return $lockedSubmission->refresh()->load([
                    'event.images',
                    'submitter',
                    'reviewer',
                ]);
            });
        } catch (Throwable $exception) {
            $this->cleanupImageFiles->removePublishedCopies($publishedImagePaths, $submission->event_id);

            throw $exception;
        }

        $this->cleanupImageFiles->removeTemporaryCopies($publishedImagePaths, $result->event_id);
        $this->cleanupImageFiles->removeAssets($removedImageAssets, $result->event_id);

        return $result;
    }
}

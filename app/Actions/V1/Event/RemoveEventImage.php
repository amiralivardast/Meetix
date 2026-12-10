<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class RemoveEventImage
{
    public function __construct(
        private readonly LockEditableEvent $lockEditableEvent,
        private readonly FindPendingEventSubmission $findPendingSubmission,
        private readonly ResolveEventImageSubmission $resolveSubmission,
        private readonly GetEventSubmissionImageUlids $getSubmissionImageUlids,
        private readonly EnsureNoPendingEventSubmissionForAdmin $ensureNoPendingSubmission,
        private readonly NormalizeEventImagePositions $normalizePositions,
        private readonly StoreEventImages $storeImages
    ) {}

    /**
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, EventImage>, submission: ?EventSubmission}
     */
    public function execute(User $user, Event $event, EventImage $image): array
    {
        $removedPath = null;
        $removedDisk = 'public';
        $result = DB::transaction(function () use (
            $user,
            $event,
            $image,
            &$removedPath,
            &$removedDisk
        ): array {
            $lockedEvent = $this->lockEditableEvent->execute($event);
            $lockedImage = $lockedEvent->images()
                ->where('ulid', $image->ulid)
                ->lockForUpdate()
                ->first();

            if (! $lockedImage) {
                throw new ApiErrorException(ApiErrorCode::EVENT_IMAGE_NOT_FOUND);
            }

            $submission = $this->findPendingSubmission->execute($lockedEvent);

            if ($user->role->hasAdminAccess()) {
                $this->ensureNoPendingSubmission->execute($submission);

                if ($lockedImage->event_submission_id !== null) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::PENDING_SUBMISSION_MUST_BE_RESOLVED,
                        'event'
                    );
                }

                $removedPath = $lockedImage->path;
                $lockedImage->delete();
                $this->normalizePositions->execute($lockedEvent->publishedImages()->get());

                return [
                    'event' => $lockedEvent->refresh()->load('publishedImages'),
                    'images' => $lockedEvent->publishedImages()->get(),
                    'submission' => null,
                ];
            }

            $submission = $this->resolveSubmission->execute($user, $lockedEvent, $submission);
            $imageUlids = $this->getSubmissionImageUlids->execute($submission, $lockedEvent);

            if (! in_array($lockedImage->ulid, $imageUlids, true)) {
                throw new ApiErrorException(ApiErrorCode::EVENT_IMAGE_NOT_FOUND);
            }

            $submission->snapshot = [
                ...$submission->snapshot,
                'images' => array_values(array_filter(
                    $imageUlids,
                    fn (string $ulid): bool => $ulid !== $lockedImage->ulid
                )),
            ];
            $submission->submitted_at = now();
            $submission->save();

            if ($lockedImage->event_submission_id === $submission->getKey()) {
                $removedPath = $lockedImage->path;
                $removedDisk = 'local';
                $lockedImage->delete();
            }

            return [
                'event' => $lockedEvent->refresh()->load('images'),
                'images' => $lockedEvent->images()->get(),
                'submission' => $submission->refresh()->setRelation(
                    'event',
                    $lockedEvent->refresh()->load('images')
                ),
            ];
        }, 3);

        if ($removedPath !== null) {
            $this->storeImages->deletePaths([$removedPath], $event->getKey(), $removedDisk);
        }

        return $result;
    }
}

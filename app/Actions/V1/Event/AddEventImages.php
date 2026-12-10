<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class AddEventImages
{
    public function __construct(
        private readonly LockEditableEvent $lockEditableEvent,
        private readonly FindPendingEventSubmission $findPendingSubmission,
        private readonly ResolveEventImageSubmission $resolveSubmission,
        private readonly GetEventSubmissionImageUlids $getSubmissionImageUlids,
        private readonly EnsureEventGalleryLimit $ensureGalleryLimit,
        private readonly StoreEventImages $storeImages,
        private readonly EnsureNoPendingEventSubmissionForAdmin $ensureNoPendingSubmission
    ) {}

    /**
     * @param  array<UploadedFile>  $files
     * @return array{event: Event, images: \Illuminate\Support\Collection<int, \App\Models\EventImage>, submission: ?EventSubmission}
     */
    public function execute(User $user, Event $event, array $files): array
    {
        $disk = $user->role->hasAdminAccess() ? 'public' : 'local';
        $storedPaths = [];

        try {
            return DB::transaction(function () use ($user, $event, $files, $disk, &$storedPaths): array {
                $lockedEvent = $this->lockEditableEvent->execute($event);
                $submission = $this->findPendingSubmission->execute($lockedEvent);

                if ($user->role->hasAdminAccess()) {
                    $this->ensureNoPendingSubmission->execute($submission);
                    $currentImages = $lockedEvent->publishedImages()->get();
                    $this->ensureGalleryLimit->execute($currentImages->count(), count($files));
                    $images = $this->storeImages->execute($lockedEvent, $files, $currentImages->count());
                    $storedPaths = $images->pluck('path')->all();

                    return [
                        'event' => $lockedEvent->refresh()->load('publishedImages'),
                        'images' => $lockedEvent->publishedImages()->get(),
                        'submission' => null,
                    ];
                }

                $submission = $this->resolveSubmission->execute($user, $lockedEvent, $submission);
                $imageUlids = $this->getSubmissionImageUlids->execute($submission, $lockedEvent);
                $this->ensureGalleryLimit->execute(count($imageUlids), count($files));
                $images = $this->storeImages->execute(
                    $lockedEvent,
                    $files,
                    count($imageUlids),
                    $submission->getKey()
                );
                $storedPaths = $images->pluck('path')->all();
                $submission->snapshot = [
                    ...$submission->snapshot,
                    'images' => [...$imageUlids, ...$images->pluck('ulid')->all()],
                ];
                $submission->submitted_at = now();
                $submission->save();

                return [
                    'event' => $lockedEvent->refresh()->load('images'),
                    'images' => $images,
                    'submission' => $submission->refresh()->setRelation(
                        'event',
                        $lockedEvent->refresh()->load('images')
                    ),
                ];
            }, 3);
        } catch (Throwable $exception) {
            $this->storeImages->deletePaths($storedPaths, $event->getKey(), $disk);

            throw $exception;
        }
    }
}

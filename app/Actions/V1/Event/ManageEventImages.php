<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

class ManageEventImages
{
    public function __construct(
        private readonly StoreEventImages $storeImages,
        private readonly SubmitEventUpdateForReview $submitForReview
    ) {}

    /**
     * @param  array<UploadedFile>  $files
     * @return array{event: Event, images: Collection<int, EventImage>, submission: ?EventSubmission}
     */
    public function append(User $user, Event $event, array $files): array
    {
        return $this->runWithFileCleanup(
            $event,
            $user->role->hasAdminAccess() ? 'public' : 'local',
            function (array &$storedPaths) use ($user, $event, $files): array {
                return DB::transaction(function () use (
                    $user,
                    $event,
                    $files,
                    &$storedPaths
                ): array {
                    $lockedEvent = $this->lockEditableEvent($event);
                    $submission = $this->pendingSubmission($lockedEvent);

                    if ($user->role->hasAdminAccess()) {
                        if ($submission !== null) {
                            $this->throwPendingSubmissionConflict();
                        }

                        $currentImages = $lockedEvent->publishedImages()->get();
                        $this->ensureGalleryLimit($currentImages->count(), count($files));
                        $images = $this->storeImages->execute(
                            $lockedEvent,
                            $files,
                            $currentImages->count()
                        );
                        $storedPaths = $images->pluck('path')->all();
                        $updatedImages = $lockedEvent->publishedImages()->get();

                        return [
                            'event' => $lockedEvent->refresh()->load('publishedImages'),
                            'images' => $updatedImages,
                            'submission' => null,
                        ];
                    }

                    $submission ??= $this->submissionForOrganizer($user, $lockedEvent);
                    $imageUlids = $this->submissionImageUlids($submission, $lockedEvent);
                    $this->ensureGalleryLimit(count($imageUlids), count($files));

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
            }
        );
    }

    /**
     * @return array{event: Event, images: Collection<int, EventImage>, submission: ?EventSubmission}
     */
    public function remove(User $user, Event $event, EventImage $image): array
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
            $lockedEvent = $this->lockEditableEvent($event);
            $lockedImage = $lockedEvent->images()
                ->where('ulid', $image->ulid)
                ->lockForUpdate()
                ->first();

            if (! $lockedImage) {
                throw new NotFoundHttpException('Event image not found.');
            }

            $submission = $this->pendingSubmission($lockedEvent);

            if ($user->role->hasAdminAccess()) {
                if ($submission !== null || $lockedImage->event_submission_id !== null) {
                    $this->throwPendingSubmissionConflict();
                }

                $removedPath = $lockedImage->path;
                $lockedImage->delete();
                $this->normalizePositions($lockedEvent->publishedImages()->get());

                return [
                    'event' => $lockedEvent->refresh()->load('publishedImages'),
                    'images' => $lockedEvent->publishedImages()->get(),
                    'submission' => null,
                ];
            }

            $submission ??= $this->submissionForOrganizer($user, $lockedEvent);
            $imageUlids = $this->submissionImageUlids($submission, $lockedEvent);

            if (! in_array($lockedImage->ulid, $imageUlids, true)) {
                throw new NotFoundHttpException('Event image not found.');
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
            $this->storeImages->deletePaths(
                [$removedPath],
                $event->getKey(),
                $removedDisk
            );
        }

        return $result;
    }

    /**
     * @param  array<string>  $imageUlids
     * @return array{event: Event, images: Collection<int, EventImage>, submission: ?EventSubmission}
     */
    public function reorder(User $user, Event $event, array $imageUlids): array
    {
        return DB::transaction(function () use ($user, $event, $imageUlids): array {
            $lockedEvent = $this->lockEditableEvent($event);
            $submission = $this->pendingSubmission($lockedEvent);

            if ($user->role->hasAdminAccess()) {
                if ($submission !== null) {
                    $this->throwPendingSubmissionConflict();
                }

                $currentImages = $lockedEvent->publishedImages()->get();
                $this->assertExactGalleryOrder(
                    $currentImages->pluck('ulid')->all(),
                    $imageUlids
                );

                foreach ($imageUlids as $position => $ulid) {
                    $currentImages->firstWhere('ulid', $ulid)
                        ->update(['position' => $position]);
                }

                return [
                    'event' => $lockedEvent->refresh()->load('publishedImages'),
                    'images' => $lockedEvent->publishedImages()->get(),
                    'submission' => null,
                ];
            }

            $submission ??= $this->submissionForOrganizer($user, $lockedEvent);
            $currentImageUlids = $this->submissionImageUlids($submission, $lockedEvent);
            $this->assertExactGalleryOrder($currentImageUlids, $imageUlids);

            $submission->snapshot = [
                ...$submission->snapshot,
                'images' => $imageUlids,
            ];
            $submission->submitted_at = now();
            $submission->save();

            return [
                'event' => $lockedEvent->refresh()->load('images'),
                'images' => $lockedEvent->images()->get(),
                'submission' => $submission->refresh()->setRelation(
                    'event',
                    $lockedEvent->refresh()->load('images')
                ),
            ];
        }, 3);
    }

    private function lockEditableEvent(Event $event): Event
    {
        $lockedEvent = Event::query()->lockForUpdate()->findOrFail($event->getKey());

        if (in_array($lockedEvent->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true)) {
            throw ValidationException::withMessages([
                'event' => ['This event cannot be edited in its current status.'],
            ]);
        }

        return $lockedEvent;
    }

    private function pendingSubmission(Event $event): ?EventSubmission
    {
        return $event->submissions()
            ->where('status', EventSubmissionStatus::PENDING)
            ->lockForUpdate()
            ->first();
    }

    private function submissionForOrganizer(User $user, Event $event): EventSubmission
    {
        return $this->submitForReview->execute($user, $event, [], null);
    }

    /**
     * @return array<string>
     */
    private function submissionImageUlids(EventSubmission $submission, Event $event): array
    {
        return $submission->snapshot['images']
            ?? $event->publishedImages()->pluck('ulid')->all();
    }

    private function ensureGalleryLimit(int $currentCount, int $newCount): void
    {
        if ($currentCount + $newCount > 5) {
            throw ValidationException::withMessages([
                'images' => ['An event can have at most 5 images.'],
            ]);
        }
    }

    /**
     * @param  Collection<int, EventImage>  $images
     */
    private function normalizePositions(Collection $images): void
    {
        foreach ($images->values() as $position => $image) {
            if ($image->position !== $position) {
                $image->update(['position' => $position]);
            }
        }
    }

    /**
     * @param  array<string>  $currentImageUlids
     * @param  array<string>  $requestedImageUlids
     */
    private function assertExactGalleryOrder(
        array $currentImageUlids,
        array $requestedImageUlids
    ): void {
        if (
            count($currentImageUlids) !== count($requestedImageUlids)
            || count(array_unique($requestedImageUlids)) !== count($requestedImageUlids)
            || array_diff($currentImageUlids, $requestedImageUlids) !== []
            || array_diff($requestedImageUlids, $currentImageUlids) !== []
        ) {
            throw ValidationException::withMessages([
                'image_ulids' => ['Provide each image in this event gallery exactly once.'],
            ]);
        }
    }

    private function throwPendingSubmissionConflict(): never
    {
        throw ValidationException::withMessages([
            'event' => ['Resolve the pending event submission before managing images directly.'],
        ]);
    }

    /**
     * @template TResult
     *
     * @param  callable(array<string>&): TResult  $callback
     * @return TResult
     */
    private function runWithFileCleanup(
        Event $event,
        string $disk,
        callable $callback
    ): mixed {
        $storedPaths = [];

        try {
            return $callback($storedPaths);
        } catch (Throwable $exception) {
            $this->storeImages->deletePaths($storedPaths, $event->getKey(), $disk);

            throw $exception;
        }
    }
}

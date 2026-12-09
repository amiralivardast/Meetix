<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ReviewEvent
{
    public function __construct(
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly GenerateUniqueEventSlug $generateSlug,
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive,
        private readonly StoreEventImages $storeImages
    ) {}

    public function execute(
        EventSubmission $submission,
        User $admin,
        bool $approved,
        ?string $rejectionReason = null
    ): EventSubmission {
        $removedImageAssets = [];
        $publishedPendingImagePaths = [];

        try {
            $result = DB::transaction(function () use (
                $submission,
                $admin,
                $approved,
                $rejectionReason,
                &$removedImageAssets,
                &$publishedPendingImagePaths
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
                $proposedStartAt = Carbon::parse(
                    $submission->snapshot['start_at'] ?? $event->start_at
                );
                $proposedEndAt = Carbon::parse(
                    $submission->snapshot['end_at'] ?? $event->end_at
                );

                if (
                    $approved && (
                        $proposedStartAt->lessThanOrEqualTo($approvalTime) ||
                        $proposedEndAt->lessThanOrEqualTo($approvalTime)
                    )
                ) {
                    throw ValidationException::withMessages([
                        'event' => ['An event cannot be approved after it has started or ended.'],
                    ]);
                }

                if ($approved) {
                    $removedImageAssets = $this->applySnapshot(
                        $event,
                        $submission,
                        $publishedPendingImagePaths
                    );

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
                    $removedImageAssets = $this->discardPendingImages($event, $submission);
                    $submission->snapshot = [
                        ...$submission->snapshot,
                        'images' => $event->publishedImages()->pluck('ulid')->all(),
                    ];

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
                    'event.images',
                    'submitter',
                    'reviewer',
                ]);
            });
        } catch (Throwable $exception) {
            $this->storeImages->deletePaths(
                $publishedPendingImagePaths,
                $submission->event_id
            );

            throw $exception;
        }

        $this->storeImages->deletePaths(
            $publishedPendingImagePaths,
            $result->event_id,
            'local'
        );

        foreach (collect($removedImageAssets)->groupBy('disk') as $disk => $assets) {
            $this->storeImages->deletePaths(
                $assets->pluck('path')->all(),
                $result->event_id,
                $disk
            );
        }

        return $result;
    }

    /**
     * @param  array<string>  $publishedPendingImagePaths
     * @return array<array{path: string, disk: string}>
     */
    private function applySnapshot(
        Event $event,
        EventSubmission $submission,
        array &$publishedPendingImagePaths
    ): array {
        $snapshot = $submission->snapshot;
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

        return $this->applyImageSnapshot(
            $event,
            $submission,
            $snapshot['images'] ?? $event->publishedImages()->pluck('ulid')->all(),
            $publishedPendingImagePaths
        );
    }

    /**
     * @param  array<string>  $imageUlids
     * @param  array<string>  $publishedPendingImagePaths
     * @return array<array{path: string, disk: string}>
     */
    private function applyImageSnapshot(
        Event $event,
        EventSubmission $submission,
        array $imageUlids,
        array &$publishedPendingImagePaths
    ): array {
        if (count($imageUlids) !== count(array_unique($imageUlids))) {
            throw ValidationException::withMessages([
                'images' => ['The event submission contains duplicate images.'],
            ]);
        }

        $images = $event->images()
            ->whereIn('ulid', $imageUlids)
            ->where(function ($query) use ($submission): void {
                $query->whereNull('event_submission_id')
                    ->orWhere('event_submission_id', $submission->getKey());
            })
            ->lockForUpdate()
            ->get()
            ->keyBy('ulid');

        if ($images->count() !== count($imageUlids)) {
            throw ValidationException::withMessages([
                'images' => ['One or more submitted images are no longer available.'],
            ]);
        }

        $pendingPaths = $images
            ->filter(fn (EventImage $image): bool => $image->event_submission_id === $submission->getKey())
            ->pluck('path')
            ->all();
        $publishedPendingImagePaths = $this->storeImages->publishPendingPaths(
            $pendingPaths,
            $event->getKey()
        );

        $removedImages = $event->images()
            ->when(
                $imageUlids !== [],
                fn ($query) => $query->whereNotIn('ulid', $imageUlids)
            )
            ->lockForUpdate()
            ->get();

        $removedAssets = $removedImages->map(fn (EventImage $image): array => [
            'path' => $image->path,
            'disk' => $image->event_submission_id === null ? 'public' : 'local',
        ])->all();
        $removedImages->each->delete();

        foreach ($imageUlids as $position => $ulid) {
            $images->get($ulid)->forceFill([
                'event_submission_id' => null,
                'position' => $position,
            ])->save();
        }

        return $removedAssets;
    }

    /**
     * @return array<array{path: string, disk: string}>
     */
    private function discardPendingImages(Event $event, EventSubmission $submission): array
    {
        $pendingImages = $event->images()
            ->where('event_submission_id', $submission->getKey())
            ->lockForUpdate()
            ->get();
        $assets = $pendingImages->map(fn (EventImage $image): array => [
            'path' => $image->path,
            'disk' => 'local',
        ])->all();
        $pendingImages->each->delete();

        return $assets;
    }
}

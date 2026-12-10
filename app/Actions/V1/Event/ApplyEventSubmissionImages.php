<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class ApplyEventSubmissionImages
{
    public function __construct(private readonly StoreEventImages $storeImages) {}

    /**
     * @param  array<string>  $imageUlids
     * @return array{removed_assets: array<array{path: string, disk: string}>, published_paths: array<string>}
     */
    public function execute(
        Event $event,
        EventSubmission $submission,
        array $imageUlids,
        array &$publishedPaths
    ): array
    {
        if (count($imageUlids) !== count(array_unique($imageUlids))) {
            throw ApiErrorException::forField(ApiErrorCode::DUPLICATE_SUBMISSION_IMAGES, 'images');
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
            throw ApiErrorException::forField(ApiErrorCode::SUBMISSION_IMAGES_UNAVAILABLE, 'images');
        }

        $pendingPaths = $images
            ->filter(fn (EventImage $image): bool => $image->event_submission_id === $submission->getKey())
            ->pluck('path')
            ->all();
        $publishedPaths = $this->storeImages->publishPendingPaths($pendingPaths, $event->getKey());

        $removedImages = $event->images()
            ->when($imageUlids !== [], fn ($query) => $query->whereNotIn('ulid', $imageUlids))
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

        return [
            'removed_assets' => $removedAssets,
            'published_paths' => $publishedPaths,
        ];
    }
}

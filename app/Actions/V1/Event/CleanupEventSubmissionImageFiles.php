<?php

namespace App\Actions\V1\Event;

use App\Models\EventSubmission;
use Illuminate\Support\Collection;

class CleanupEventSubmissionImageFiles
{
    public function __construct(private readonly StoreEventImages $storeImages) {}

    /**
     * @param  array<string>  $publishedPaths
     */
    public function removePublishedCopies(array $publishedPaths, int $eventId): void
    {
        $this->storeImages->deletePaths($publishedPaths, $eventId);
    }

    /**
     * @param  array<string>  $publishedPaths
     */
    public function removeTemporaryCopies(array $publishedPaths, int $eventId): void
    {
        $this->storeImages->deletePaths($publishedPaths, $eventId, 'local');
    }

    /**
     * @param  array<array{path: string, disk: string}>  $removedAssets
     */
    public function removeAssets(array $removedAssets, int $eventId): void
    {
        foreach (collect($removedAssets)->groupBy('disk') as $disk => $assets) {
            $this->storeImages->deletePaths($assets->pluck('path')->all(), $eventId, $disk);
        }
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\EventSubmission;

class ApplyEventSubmissionSnapshot
{
    public function __construct(
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive,
        private readonly GenerateUniqueEventSlug $generateSlug,
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly ApplyEventSubmissionImages $applyImages
    ) {}

    /**
     * @return array{removed_assets: array<array{path: string, disk: string}>, published_paths: array<string>}
     */
    public function execute(
        Event $event,
        EventSubmission $submission,
        array &$publishedImagePaths
    ): array
    {
        $snapshot = $submission->snapshot;
        $this->ensureCategoryIsActive->execute((int) $snapshot['category_id']);

        $event->category_id = $snapshot['category_id'];
        $event->title = $snapshot['title'];
        $event->slug = $this->generateSlug->execute($snapshot['slug'], $event);
        $event->description = $snapshot['description'];
        $event->location = $snapshot['location'];
        $event->start_at = $snapshot['start_at'];
        $event->end_at = $snapshot['end_at'];
        $event->save();

        $this->syncTicketTypes->execute($event, $snapshot['ticket_types'] ?? []);

        return $this->applyImages->execute(
            $event,
            $submission,
            $snapshot['images'] ?? $event->publishedImages()->pluck('ulid')->all(),
            $publishedImagePaths
        );
    }
}

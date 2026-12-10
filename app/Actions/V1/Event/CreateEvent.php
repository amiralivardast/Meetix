<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class CreateEvent
{
    public function __construct(
        private readonly CreateEventSubmission $createSubmission,
        private readonly GenerateUniqueEventSlug $generateSlug,
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly BuildEventSubmissionSnapshot $buildSnapshot,
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive,
        private readonly StoreEventImages $storeImages
    ) {}

    public function execute(array $data, User $user): Event|EventSubmission
    {
        $storedImagePaths = [];
        $eventId = null;
        $imageDisk = $user->role->hasAdminAccess() ? 'public' : 'local';

        try {
            return DB::transaction(function () use (
                $data,
                $user,
                &$storedImagePaths,
                &$eventId
            ) {
                $this->ensureCategoryIsActive->execute((int) $data['category_id']);

                $isAdmin = $user->role->hasAdminAccess();

                $ticketTypes = $data['ticket_types'];
                $imageFiles = $data['images'] ?? [];
                unset($data['ticket_types'], $data['images']);

                if (count($imageFiles) > 5) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::EVENT_IMAGE_LIMIT_EXCEEDED,
                        'images'
                    );
                }

                $slug = $this->generateSlug->execute(Str::slug($data['title']));

                $event = Event::create([
                    ...$data,
                    'organizer_id' => $user->id,
                    'slug' => $slug,
                    'status' => $isAdmin
                        ? EventStatus::PUBLISHED
                        : EventStatus::PENDING,
                    'approved_by' => null,
                    'approved_at' => null,
                ]);
                $eventId = $event->getKey();

                if ($isAdmin) {
                    $this->storeImages->execute($event, $imageFiles, 0);
                    $storedImagePaths = $event->images()->pluck('path')->all();
                    $this->syncTicketTypes->execute($event, $ticketTypes);

                    return $event->refresh();
                }

                $snapshot = $this->buildSnapshot->execute(
                    $event,
                    $data,
                    $ticketTypes
                );

                $submission = $this->createSubmission->execute(
                    $event,
                    $user,
                    $snapshot
                );
                $images = $this->storeImages->execute(
                    $event,
                    $imageFiles,
                    0,
                    $submission->getKey()
                );
                $storedImagePaths = $images->pluck('path')->all();

                $submission->snapshot = [
                    ...$submission->snapshot,
                    'images' => $images->pluck('ulid')->all(),
                ];
                $submission->save();

                return $submission->refresh()->setRelation(
                    'event',
                    $event->refresh()->load('images')
                );
            });
        } catch (Throwable $exception) {
            if ($eventId !== null) {
                $this->storeImages->deletePaths($storedImagePaths, $eventId, $imageDisk);
            }

            throw $exception;
        }
    }
}

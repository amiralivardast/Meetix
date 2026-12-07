<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateEvent
{
    public function __construct(
        private readonly CreateEventSubmission $createSubmission,
        private readonly GenerateUniqueEventSlug $generateSlug,
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly BuildEventSubmissionSnapshot $buildSnapshot,
        private readonly EnsureEventCategoryIsActive $ensureCategoryIsActive
    ) {}

    public function execute(array $data, User $user): Event|EventSubmission
    {
        return DB::transaction(function () use ($data, $user) {
            $this->ensureCategoryIsActive->execute((int) $data['category_id']);

            $isAdmin = $user->role === UserRole::ADMIN;

            $ticketTypes = $data['ticket_types'];
            unset($data['ticket_types']);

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

            if ($isAdmin) {
                $this->syncTicketTypes->execute($event, $ticketTypes);

                return $event->refresh();
            }

            $snapshot = $this->buildSnapshot->execute(
                $event,
                $data,
                $ticketTypes
            );
            $event = $event->refresh();

            return $this->createSubmission->execute($event, $user, $snapshot);
        });
    }
}

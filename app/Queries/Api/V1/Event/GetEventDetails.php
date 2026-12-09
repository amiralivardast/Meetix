<?php

namespace App\Queries\Api\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;

class GetEventDetails
{
    public function execute(string $eventSlug, ?User $user): ?Event
    {
        $event = Event::where('slug', $eventSlug)->first();

        if (! $event) {
            return null;
        }

        $canManage = $user?->can('manageTicketTypes', $event) ?? false;
        $ticketTypes = $event->ticketTypes();

        if (! $canManage) {
            if (
                $event->status !== EventStatus::PUBLISHED ||
                $event->end_at->lessThanOrEqualTo(now())
            ) {
                return null;
            }

            $ticketTypes->where('is_active', true);

            if (! $ticketTypes->exists()) {
                return null;
            }
        }

        $event->setRelation('ticketTypes', $ticketTypes->get());
        $relations = ['category', 'organizer', 'publishedImages'];

        if ($canManage) {
            $relations[] = 'pendingSubmission.event.images';
        }

        $event->loadMissing($relations);

        return $event;
    }
}

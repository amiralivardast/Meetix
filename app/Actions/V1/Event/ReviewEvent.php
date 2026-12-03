<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewEvent
{
    public function execute(
        Event $event,
        User $admin,
        bool $approved,
        ?string $rejectionReason = null
    ): Event {
        return DB::transaction(function () use (
            $event,
            $admin,
            $approved,
            $rejectionReason
        ) {
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if ($event->status !== EventStatus::PENDING) {
                throw ValidationException::withMessages([
                    'event' => [
                        'Only pending events can be reviewed.',
                    ],
                ]);
            }

            $event->update([
                'status' => $approved
                    ? EventStatus::PUBLISHED
                    : EventStatus::REJECTED,

                'approved_by' => $approved
                    ? $admin->id
                    : null,

                'approved_at' => $approved
                    ? now()
                    : null,

                'rejection_reason' => $approved
                    ? null
                    : $rejectionReason,
            ]);

            return $event->refresh();
        });
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventSubmission;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteEvent
{
    public function execute(Event $event): void
    {
        DB::transaction(function () use ($event) {
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if ($event->status === EventStatus::COMPLETED) {
                throw ValidationException::withMessages([
                    'event' => [
                        'Completed events cannot be cancelled.',
                    ],
                ]);
            }

            EventSubmission::query()
                ->where('event_id', $event->id)
                ->where('status', EventSubmissionStatus::PENDING)
                ->update([
                    'status' => EventSubmissionStatus::CANCELLED,
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);

            $event->update(['status' => EventStatus::CANCELLED]);
        }, 3);
    }
}

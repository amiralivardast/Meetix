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
    public function __construct(
        private readonly CancelPendingBookings $cancelPendingBookings,
        private readonly CancelActiveEventTickets $cancelActiveTickets,
        private readonly StoreEventImages $storeImages
    ) {}

    public function execute(Event $event): void
    {
        $pendingImagePaths = [];
        DB::transaction(function () use ($event, &$pendingImagePaths) {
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

            if ($event->start_at->lessThanOrEqualTo(now())) {
                throw ValidationException::withMessages([
                    'event' => [
                        'Events cannot be cancelled after they have started.',
                    ],
                ]);
            }

            $pendingSubmissions = EventSubmission::query()
                ->where('event_id', $event->id)
                ->where('status', EventSubmissionStatus::PENDING)
                ->lockForUpdate()
                ->get();

            $pendingImageQuery = $event->images()
                ->whereIn('event_submission_id', $pendingSubmissions->modelKeys())
                ->lockForUpdate();
            $pendingImagePaths = $pendingImageQuery->pluck('path')->all();
            $pendingImageQuery->delete();

            EventSubmission::query()
                ->whereKey($pendingSubmissions->modelKeys())
                ->update([
                    'status' => EventSubmissionStatus::CANCELLED,
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);

            $this->cancelPendingBookings->execute($event);
            $this->cancelActiveTickets->execute($event);

            $event->update(['status' => EventStatus::CANCELLED]);
        }, 3);

        $this->storeImages->deletePaths($pendingImagePaths, $event->getKey(), 'local');
    }
}

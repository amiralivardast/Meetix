<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Models\Event;
use App\Models\EventSubmission;
use Illuminate\Support\Facades\DB;

class FinalizeEndedEvents
{
    public function __construct(
        private readonly CancelPendingBookings $cancelPendingBookings
    ) {}

    /**
     * @return array{events: int, submissions: int, bookings: int}
     */
    public function execute(): array
    {
        $eventIds = Event::query()
            ->where('end_at', '<=', now())
            ->where(function ($query) {
                $query->whereIn('status', [
                    EventStatus::PENDING->value,
                    EventStatus::PUBLISHED->value,
                ])->orWhereHas('submissions', fn ($query) => $query
                    ->where('status', EventSubmissionStatus::PENDING->value));
            })
            ->orderBy('id')
            ->pluck('id');

        $totals = ['events' => 0, 'submissions' => 0, 'bookings' => 0];

        foreach ($eventIds as $eventId) {
            $result = DB::transaction(function () use ($eventId) {
                $event = Event::query()->lockForUpdate()->find($eventId);

                if (! $event || $event->end_at->greaterThan(now())) {
                    return ['events' => 0, 'submissions' => 0, 'bookings' => 0];
                }

                $pendingSubmissions = EventSubmission::query()
                    ->where('event_id', $event->id)
                    ->where('status', EventSubmissionStatus::PENDING->value)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($pendingSubmissions as $submission) {
                    $submission->update([
                        'status' => EventSubmissionStatus::CANCELLED,
                        'cancelled_at' => now(),
                    ]);
                }

                $eventChanged = false;

                if ($event->status === EventStatus::PENDING) {
                    $event->status = EventStatus::CANCELLED;
                    $eventChanged = true;
                } elseif ($event->status === EventStatus::PUBLISHED) {
                    $event->status = EventStatus::COMPLETED;
                    $eventChanged = true;
                }

                if ($eventChanged) {
                    $event->save();
                }

                $bookingCount = $this->cancelPendingBookings->execute($event);

                return [
                    'events' => (int) $eventChanged,
                    'submissions' => $pendingSubmissions->count(),
                    'bookings' => $bookingCount,
                ];
            }, 3);

            foreach ($totals as $key => $count) {
                $totals[$key] += $result[$key];
            }
        }

        return $totals;
    }
}

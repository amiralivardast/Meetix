<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewEvent
{
    public function execute(
        EventSubmission $submission,
        User $admin,
        bool $approved,
        ?string $rejectionReason = null
    ): EventSubmission {
        return DB::transaction(function () use (
            $submission,
            $admin,
            $approved,
            $rejectionReason
        ) {
            $submission = EventSubmission::query()
                ->lockForUpdate()
                ->findOrFail($submission->id);

            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($submission->event_id);

            if ($submission->status === EventSubmissionStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'submission' => ['This submission was cancelled with its event.'],
                ]);
            }

            if ($submission->status !== EventSubmissionStatus::PENDING) {
                throw ValidationException::withMessages([
                    'submission' => ['This submission has already been reviewed.'],
                ]);
            }

            if ($approved && $event->status === EventStatus::CANCELLED) {
                throw ValidationException::withMessages([
                    'event' => ['A cancelled event cannot be approved.'],
                ]);
            }

            if ($approved) {
                $this->applySnapshot($event, $submission->snapshot);

                $event->status = EventStatus::PUBLISHED;
                $event->approved_by = $admin->id;
                $event->approved_at = now();
                $event->rejection_reason = null;
                $event->save();

                $submission->status = EventSubmissionStatus::APPROVED;
                $submission->rejection_reason = null;
            } else {
                $submission->status = EventSubmissionStatus::REJECTED;
                $submission->rejection_reason = $rejectionReason;

                if (
                    $submission->type === EventSubmissionType::CREATE &&
                    $event->status !== EventStatus::CANCELLED
                ) {
                    $event->status = EventStatus::REJECTED;
                    $event->rejection_reason = $rejectionReason;
                    $event->save();
                }
            }

            $submission->reviewed_by = $admin->id;
            $submission->reviewed_at = now();
            $submission->save();

            return $submission->refresh()->load([
                'event',
                'submitter',
                'reviewer',
            ]);
        });
    }

    private function applySnapshot(Event $event, array $snapshot): void
    {
        $slug = $snapshot['slug'];

        $baseSlug = $slug;
        $counter = 1;

        while (
            Event::where('slug', $slug)
                ->where('id', '!=', $event->id)
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter++;
        }

        $event->category_id = $snapshot['category_id'];
        $event->title = $snapshot['title'];
        $event->slug = $slug;
        $event->description = $snapshot['description'];
        $event->location = $snapshot['location'];
        $event->start_at = $snapshot['start_at'];
        $event->end_at = $snapshot['end_at'];
        $event->save();

        $this->syncTicketTypes($event, $snapshot['ticket_types'] ?? []);
    }

    private function syncTicketTypes(Event $event, array $ticketTypes): void
    {
        $submittedIds = [];

        foreach ($ticketTypes as $ticketType) {
            if (! empty($ticketType['id'])) {
                $model = $event->ticketTypes()
                    ->lockForUpdate()
                    ->find($ticketType['id']);

                if (! $model) {
                    throw ValidationException::withMessages([
                        'ticket_types' => [
                            'A ticket type does not belong to this event.',
                        ],
                    ]);
                }

                if ($ticketType['capacity'] < $model->reserved_quantity) {
                    throw ValidationException::withMessages([
                        'ticket_types' => [
                            'Capacity cannot be lower than reserved quantity.',
                        ],
                    ]);
                }

                $model->name = $ticketType['name'];
                $model->description = $ticketType['description'] ?? null;
                $model->price = $ticketType['price'];
                $model->capacity = $ticketType['capacity'];
                $model->sales_start_at = $ticketType['sales_start_at'];
                $model->sales_end_at = $ticketType['sales_end_at'];
                $model->is_active = $ticketType['is_active'] ?? true;
                $model->save();
            } else {
                $model = $event->ticketTypes()->create([
                    'name' => $ticketType['name'],
                    'description' => $ticketType['description'] ?? null,
                    'price' => $ticketType['price'],
                    'capacity' => $ticketType['capacity'],
                    'sales_start_at' => $ticketType['sales_start_at'],
                    'sales_end_at' => $ticketType['sales_end_at'],
                    'is_active' => $ticketType['is_active'] ?? true,
                ]);
            }

            $submittedIds[] = $model->id;
        }

        $event->ticketTypes()
            ->whereNotIn('id', $submittedIds)
            ->update(['is_active' => false]);
    }
}

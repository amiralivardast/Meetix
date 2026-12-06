<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateEvent
{
    public function __construct(
        private readonly UpdateEventDirectly $updateEventDirectly,
        private readonly SubmitEventUpdateForReview $submitEventUpdateForReview
    ) {}

    public function execute(
        User $user,
        Event $event,
        array $data
    ): Event|EventSubmission {
        return DB::transaction(function () use ($user, $event, $data) {
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            $ticketTypes = $data['ticket_types'] ?? null;
            unset($data['ticket_types']);

            $this->ensureEventCanBeEdited($event);

            if ($user->role === UserRole::ADMIN) {
                return $this->updateEventDirectly->execute(
                    $event,
                    $data,
                    $ticketTypes
                );
            }

            return $this->submitEventUpdateForReview->execute(
                $user,
                $event,
                $data,
                $ticketTypes
            );
        });
    }

    private function ensureEventCanBeEdited(Event $event): void
    {
        if (in_array($event->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true)) {
            throw ValidationException::withMessages([
                'event' => [
                    'This event cannot be edited in its current status.',
                ],
            ]);
        }
    }
}

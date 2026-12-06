<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateEvent
{
    public function __construct(
        private readonly UpdateEventSubmission $updateSubmission,
        private readonly SyncEventTicketTypes $syncTicketTypes,
        private readonly GenerateUniqueEventSlug $generateSlug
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

            if ($user->role === UserRole::ADMIN) {
                $this->updateSlug($data, $event);

                $event->update($data);

                if ($ticketTypes !== null) {
                    $this->syncTicketTypes->execute($event, $ticketTypes);
                }

                return $event->refresh();
            }

            if (! in_array($event->status, [
                EventStatus::PENDING,
                EventStatus::PUBLISHED,
                EventStatus::REJECTED,
            ], true)) {
                throw ValidationException::withMessages([
                    'event' => [
                        'This event cannot be edited in its current status.',
                    ],
                ]);
            }

            $pendingSubmission = $event->submissions()
                ->where('status', EventSubmissionStatus::PENDING)
                ->lockForUpdate()
                ->first();

            // Update an existing pending CREATE submission.
            if ($event->status === EventStatus::PENDING) {
                if (
                    ! $pendingSubmission ||
                    $pendingSubmission->type !== EventSubmissionType::CREATE
                ) {
                    throw ValidationException::withMessages([
                        'event' => [
                            'The pending event submission was not found.',
                        ],
                    ]);
                }

                $snapshot = $this->makeSnapshot(
                    $event,
                    $data,
                    $ticketTypes,
                    $pendingSubmission->snapshot
                );

                $this->validateTicketTypeOwnership(
                    $event,
                    $snapshot['ticket_types']
                );

                return $this->updateSubmission->execute(
                    $event,
                    $user,
                    EventSubmissionType::CREATE,
                    $snapshot,
                    $pendingSubmission
                );
            }

            if ($pendingSubmission) {
                throw ValidationException::withMessages([
                    'event' => [
                        'This event already has a pending submission.',
                    ],
                ]);
            }

            // For a rejected CREATE, reuse its last proposed snapshot.
            $previousSnapshot = null;

            if ($event->status === EventStatus::REJECTED) {
                $previousSnapshot = $event->submissions()
                    ->where('type', EventSubmissionType::CREATE)
                    ->where('status', EventSubmissionStatus::REJECTED)
                    ->latest('submitted_at')
                    ->first()
                    ?->snapshot;
            }

            $snapshot = $this->makeSnapshot(
                $event,
                $data,
                $ticketTypes,
                $previousSnapshot
            );

            $this->validateTicketTypeOwnership(
                $event,
                $snapshot['ticket_types']
            );

            $type = $event->status === EventStatus::PUBLISHED
                ? EventSubmissionType::UPDATE
                : EventSubmissionType::CREATE;

            return $this->updateSubmission->execute(
                $event,
                $user,
                $type,
                $snapshot
            );
        });
    }

    private function makeSnapshot(
        Event $event,
        array $data,
        ?array $ticketTypes,
        ?array $previousSnapshot = null
    ): array {
        if ($previousSnapshot !== null) {
            $snapshot = $previousSnapshot;
        } else {
            $event->loadMissing('ticketTypes');

            $snapshot = [
                'category_id' => $event->category_id,
                'title' => $event->title,
                'slug' => $event->slug,
                'description' => $event->description,
                'location' => $event->location,
                'start_at' => $event->start_at?->toISOString(),
                'end_at' => $event->end_at?->toISOString(),

                'ticket_types' => $event->ticketTypes->map(
                    fn ($ticketType) => [
                        'id' => $ticketType->id,
                        'name' => $ticketType->name,
                        'description' => $ticketType->description,
                        'price' => $ticketType->price,
                        'capacity' => $ticketType->capacity,
                        'sales_start_at' => $ticketType->sales_start_at?->toISOString(),
                        'sales_end_at' => $ticketType->sales_end_at?->toISOString(),
                        'is_active' => $ticketType->is_active,
                    ]
                )->all(),
            ];
        }

        $snapshot = array_merge($snapshot, $data);

        if ($ticketTypes !== null) {
            $snapshot['ticket_types'] = $this->normalizeTicketTypes(
                $ticketTypes
            );
        }

        if (
            isset($data['title']) &&
            $data['title'] !== $snapshot['title']
        ) {
            $snapshot['slug'] = $this->generateSlug->execute(
                Str::slug($data['title']),
                $event
            );
        }

        return $snapshot;
    }

    private function normalizeTicketTypes(array $ticketTypes): array
    {
        return array_map(fn (array $ticketType) => [
            'id' => $ticketType['id'] ?? null,
            'name' => $ticketType['name'],
            'description' => $ticketType['description'] ?? null,
            'price' => $ticketType['price'],
            'capacity' => $ticketType['capacity'],
            'sales_start_at' => $ticketType['sales_start_at'],
            'sales_end_at' => $ticketType['sales_end_at'],
            'is_active' => $ticketType['is_active'] ?? true,
        ], $ticketTypes);
    }

    private function validateTicketTypeOwnership(
        Event $event,
        array $ticketTypes
    ): void {
        $submittedIds = collect($ticketTypes)
            ->pluck('id')
            ->filter()
            ->unique();

        if ($submittedIds->isEmpty()) {
            return;
        }

        $ownedIds = $event->ticketTypes()
            ->whereIn('id', $submittedIds)
            ->pluck('id');

        if ($submittedIds->count() !== $ownedIds->count()) {
            throw ValidationException::withMessages([
                'ticket_types' => [
                    'One or more ticket types do not belong to this event.',
                ],
            ]);
        }
    }

    private function updateSlug(array &$data, Event $event): void
    {
        if (
            ! isset($data['title']) ||
            $data['title'] === $event->title
        ) {
            return;
        }

        $data['slug'] = $this->generateSlug->execute(
            Str::slug($data['title']),
            $event
        );
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BuildEventSubmissionSnapshot
{
    public function __construct(
        private readonly GenerateUniqueEventSlug $generateSlug
    ) {}

    public function execute(
        Event $event,
        array $data,
        ?array $ticketTypes,
        ?array $previousSnapshot = null
    ): array {
        $snapshot = $previousSnapshot ?? $this->eventSnapshot($event);
        $snapshot['images'] ??= $event->publishedImages()->pluck('ulid')->all();
        $previousTitle = $snapshot['title'] ?? null;
        $snapshot = array_merge($snapshot, $data);

        if ($ticketTypes !== null) {
            $snapshot['ticket_types'] = $this->normalizeTicketTypes($ticketTypes);
        }

        if (
            isset($data['title']) &&
            $data['title'] !== $previousTitle
        ) {
            $snapshot['slug'] = $this->generateSlug->execute(
                Str::slug($data['title']),
                $event
            );
        }

        $this->validateTicketTypeOwnership($event, $snapshot['ticket_types']);

        return $snapshot;
    }

    private function eventSnapshot(Event $event): array
    {
        $event->loadMissing('ticketTypes');

        return [
            'category_id' => $event->category_id,
            'title' => $event->title,
            'slug' => $event->slug,
            'description' => $event->description,
            'location' => $event->location,
            'start_at' => $event->start_at?->toISOString(),
            'end_at' => $event->end_at?->toISOString(),
            'images' => $event->publishedImages()->pluck('ulid')->all(),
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
}

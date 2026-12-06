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
        private readonly GenerateUniqueEventSlug $generateSlug
    ) {}

    public function execute(array $data, User $user): Event|EventSubmission
    {
        return DB::transaction(function () use ($data, $user) {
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
                $this->syncTicketTypes($event, $ticketTypes);

                return $event->refresh();
            }

            $snapshot = $this->makeSnapshot($data, $slug, $ticketTypes);
            $event = $event->refresh();

            return $this->createSubmission->execute($event, $user, $snapshot);
        });
    }

    private function makeSnapshot(array $data, string $slug, array $ticketTypes): array
    {
        return [
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'slug' => $slug,
            'description' => $data['description'],
            'location' => $data['location'],
            'start_at' => $data['start_at'],
            'end_at' => $data['end_at'],
            'ticket_types' => $this->normalizeTicketTypes($ticketTypes),
        ];
    }

    private function normalizeTicketTypes(array $ticketTypes): array
    {
        return array_map(function (array $ticketType) {
            return [
                'id' => $ticketType['id'] ?? null,
                'name' => $ticketType['name'],
                'description' => $ticketType['description'] ?? null,
                'price' => $ticketType['price'],
                'capacity' => $ticketType['capacity'],
                'sales_start_at' => $ticketType['sales_start_at'],
                'sales_end_at' => $ticketType['sales_end_at'],
                'is_active' => $ticketType['is_active'] ?? true,
            ];
        }, $ticketTypes);
    }

    private function syncTicketTypes(Event $event, array $ticketTypes): void
    {
        foreach ($ticketTypes as $ticketType) {
            $event->ticketTypes()->create([
                'name' => $ticketType['name'],
                'description' => $ticketType['description'] ?? null,
                'price' => $ticketType['price'],
                'capacity' => $ticketType['capacity'],
                'sales_start_at' => $ticketType['sales_start_at'],
                'sales_end_at' => $ticketType['sales_end_at'],
                'is_active' => $ticketType['is_active'] ?? true,
            ]);
        }
    }
}

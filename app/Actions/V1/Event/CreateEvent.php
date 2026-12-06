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

class CreateEvent
{
    public function execute(array $data, User $user): Event
    {
        return DB::transaction(function () use ($data, $user) {
            $isAdmin = $user->role === UserRole::ADMIN;

            $ticketTypes = $data['ticket_types'];
            unset($data['ticket_types']);

            $slug = $this->generateSlug($data['title']);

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

            $snapshot = $this->makeSnapshot($data, $slug, $ticketTypes);

            if ($isAdmin) {
                $this->syncTicketTypes($event, $ticketTypes);
            } else {
                EventSubmission::create([
                    'event_id' => $event->id,
                    'submitted_by' => $user->id,
                    'type' => EventSubmissionType::CREATE,
                    'status' => EventSubmissionStatus::PENDING,
                    'snapshot' => $snapshot,
                    'submitted_at' => now(),
                ]);
            }

            return $event->refresh();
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

    private function generateSlug(string $title): string
    {
        $baseSlug = Str::slug($title);
        $slug = $baseSlug;
        $counter = 1;

        while (Event::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return $slug;
    }
}
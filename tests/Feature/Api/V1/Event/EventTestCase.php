<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventImage;
use App\Models\EventSubmission;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class EventTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(UserRole $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function makeCategory(array $attributes = []): Category
    {
        static $sequence = 0;
        $sequence++;

        return Category::create([
            'name' => "Event Category {$sequence}",
            'slug' => "event-category-{$sequence}",
            ...$attributes,
        ]);
    }

    protected function makeEvent(
        ?User $owner = null,
        EventStatus $status = EventStatus::PUBLISHED,
        array $attributes = []
    ): Event {
        static $sequence = 0;
        $sequence++;
        $owner ??= $this->makeUser(UserRole::ORGANIZER);
        $category = $this->makeCategory();

        return Event::create([
            'organizer_id' => $owner->id,
            'category_id' => $category->id,
            'title' => "Test Event {$sequence}",
            'slug' => "test-event-{$sequence}",
            'description' => 'Event feature test description.',
            'location' => 'Test Hall',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
            'status' => $status,
            ...$attributes,
        ]);
    }

    protected function makeTicketType(Event $event, array $attributes = []): TicketType
    {
        $reservedQuantity = $attributes['reserved_quantity'] ?? null;
        unset($attributes['reserved_quantity']);

        $ticketType = $event->ticketTypes()->create([
            'name' => 'General',
            'description' => 'General admission.',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now()->addDays(9),
            ...$attributes,
        ]);

        if ($reservedQuantity !== null) {
            $ticketType->forceFill(['reserved_quantity' => $reservedQuantity])->save();
        }

        return $ticketType->refresh();
    }

    protected function makeEventImage(
        Event $event,
        int $position,
        ?EventSubmission $submission = null
    ): EventImage {
        return $event->images()->create([
            'event_submission_id' => $submission?->getKey(),
            'path' => "events/{$event->getKey()}/test-image-{$position}.jpg",
            'position' => $position,
        ]);
    }

    protected function makeSubmission(
        Event $event,
        User $submitter,
        EventSubmissionType $type = EventSubmissionType::UPDATE,
        EventSubmissionStatus $status = EventSubmissionStatus::PENDING,
        ?array $snapshot = null
    ): EventSubmission {
        return EventSubmission::create([
            'event_id' => $event->id,
            'submitted_by' => $submitter->id,
            'type' => $type,
            'status' => $status,
            'snapshot' => $snapshot ?? $this->snapshot($event),
            'submitted_at' => now(),
        ]);
    }

    protected function snapshot(Event $event, array $overrides = []): array
    {
        $ticketTypes = $event->ticketTypes->map(fn (TicketType $ticketType) => [
            'id' => $ticketType->id,
            'name' => $ticketType->name,
            'description' => $ticketType->description,
            'price' => $ticketType->price,
            'capacity' => $ticketType->capacity,
            'sales_start_at' => $ticketType->sales_start_at->toISOString(),
            'sales_end_at' => $ticketType->sales_end_at->toISOString(),
            'is_active' => $ticketType->is_active,
        ])->all();

        return array_replace([
            'category_id' => $event->category_id,
            'title' => $event->title,
            'slug' => $event->slug,
            'description' => $event->description,
            'location' => $event->location,
            'start_at' => $event->start_at->toISOString(),
            'end_at' => $event->end_at->toISOString(),
            'ticket_types' => $ticketTypes,
        ], $overrides);
    }

    protected function validEventPayload(?Category $category = null): array
    {
        $category ??= $this->makeCategory();

        return [
            'category_id' => $category->id,
            'title' => 'Community Concert',
            'description' => 'A live music event for the community.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10)->toISOString(),
            'end_at' => now()->addDays(10)->addHour()->toISOString(),
            'ticket_types' => [$this->validTicketTypePayload()],
        ];
    }

    protected function validTicketTypePayload(array $overrides = []): array
    {
        return [
            'name' => 'General',
            'description' => 'General admission.',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now()->toISOString(),
            'sales_end_at' => now()->addDays(9)->toISOString(),
            ...$overrides,
        ];
    }
}

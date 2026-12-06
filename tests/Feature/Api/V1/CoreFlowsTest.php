<?php

namespace Tests\Feature\Api\V1;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\UserRole;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventSubmission;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoreFlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizer_event_submission_is_pending_until_admin_approves_it(): void
    {
        $organizer = User::factory()->create(['role' => UserRole::ORGANIZER]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $category = Category::create(['name' => 'Music', 'slug' => 'music']);

        Sanctum::actingAs($organizer);
        $response = $this->postJson('/api/v1/events', $this->eventPayload($category))
            ->assertCreated();

        $eventId = $response->json('data.id');
        $submissionId = $response->json('submission.id');
        $submissionUlid = EventSubmission::findOrFail($submissionId)->ulid;
        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'status' => EventStatus::PENDING->value,
        ]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submissionId,
            'status' => EventSubmissionStatus::PENDING->value,
        ]);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/event-submissions/{$submissionUlid}/approve")
            ->assertOk()
            ->assertJsonPath('data.attributes.status', 'approved');

        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'status' => EventStatus::PUBLISHED->value,
            'approved_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $eventId,
            'name' => 'General',
            'capacity' => 20,
        ]);
    }

    public function test_customer_cannot_create_an_event(): void
    {
        $customer = User::factory()->create(['role' => UserRole::CUSTOMER]);
        $category = Category::create(['name' => 'Music', 'slug' => 'music']);
        Sanctum::actingAs($customer);

        $this->postJson('/api/v1/events', $this->eventPayload($category))
            ->assertForbidden();

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_update_submission_does_not_change_published_event_until_approved(): void
    {
        $organizer = User::factory()->create(['role' => UserRole::ORGANIZER]);
        $admin = User::factory()->create(['role' => UserRole::ADMIN]);
        $category = Category::create(['name' => 'Music', 'slug' => 'music']);
        $event = Event::create([
            'organizer_id' => $organizer->id,
            'category_id' => $category->id,
            'title' => 'Original Event',
            'slug' => 'original-event',
            'description' => 'Original description',
            'location' => 'Hall A',
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
            'status' => EventStatus::PUBLISHED,
        ]);
        $ticketType = TicketType::create([
            'event_id' => $event->id,
            'name' => 'General',
            'price' => 1000,
            'capacity' => 20,
            'sales_start_at' => now(),
            'sales_end_at' => now()->addDays(9),
        ]);

        Sanctum::actingAs($organizer);
        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'title' => 'Updated Event',
            'ticket_types' => [[
                'id' => $ticketType->id,
                'name' => 'General',
                'price' => 1200,
                'capacity' => 20,
                'sales_start_at' => now()->toISOString(),
                'sales_end_at' => now()->addDays(9)->toISOString(),
            ]],
        ])->assertOk()->assertJsonPath('data.attributes.status', 'pending');

        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $this->assertSame('Original Event', $event->fresh()->title);

        Sanctum::actingAs($admin);
        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk();

        $this->assertSame('Updated Event', $event->fresh()->title);
        $this->assertSame(1200, $ticketType->fresh()->price);
    }

    public function test_invalid_event_payload_returns_validation_messages(): void
    {
        $organizer = User::factory()->create(['role' => UserRole::ORGANIZER]);
        Sanctum::actingAs($organizer);

        $this->postJson('/api/v1/events', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'category_id', 'title', 'description', 'location',
                'start_at', 'end_at', 'ticket_types',
            ]);
    }

    private function eventPayload(Category $category): array
    {
        return [
            'category_id' => $category->id,
            'title' => 'Community Concert',
            'description' => 'A live music event for the community.',
            'location' => 'Main Hall',
            'start_at' => now()->addDays(10)->toISOString(),
            'end_at' => now()->addDays(10)->addHour()->toISOString(),
            'ticket_types' => [[
                'name' => 'General',
                'price' => 1000,
                'capacity' => 20,
                'sales_start_at' => now()->toISOString(),
                'sales_end_at' => now()->addDays(9)->toISOString(),
            ]],
        ];
    }
}

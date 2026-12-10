<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\EventSubmission;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreEventTest extends EventTestCase
{
    public function test_organizer_creates_pending_event_and_ticket_types_only_in_submission_snapshot(): void
    {
        $organizer = $this->makeUser(UserRole::ORGANIZER);
        $payload = $this->validEventPayload();
        $this->actingAs($organizer);

        $response = $this->postJson('/api/v1/events', $payload)
            ->assertCreated()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('submission.attributes.type', 'create')
            ->assertJsonPath('submission.attributes.status', 'pending');

        $eventId = $response->json('data.id');
        $submissionId = $response->json('submission.id');
        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'organizer_id' => $organizer->id,
            'status' => EventStatus::PENDING->value,
        ]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submissionId,
            'event_id' => $eventId,
            'submitted_by' => $organizer->id,
            'type' => EventSubmissionType::CREATE->value,
            'status' => EventSubmissionStatus::PENDING->value,
        ]);
        $this->assertDatabaseCount('ticket_types', 0);

        $submission = EventSubmission::findOrFail($submissionId);
        $this->assertSame('General', $submission->snapshot['ticket_types'][0]['name']);
        $this->assertSame($response->json('data.attributes.slug'), $submission->snapshot['slug']);
        $this->assertSame(null, $submission->snapshot['ticket_types'][0]['id']);
        $this->assertSame(1000, $submission->snapshot['ticket_types'][0]['price']);
        $this->assertSame(true, $submission->snapshot['ticket_types'][0]['is_active']);
    }

    public function test_admin_creates_published_event_and_persisted_ticket_types_immediately(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $this->actingAs($admin);

        $response = $this->postJson('/api/v1/events', $this->validEventPayload())
            ->assertCreated()
            ->assertJsonPath('data.attributes.status', 'published')
            ->assertJsonPath('data.relationships.ticket_types.0.attributes.name', 'General');

        $eventId = $response->json('data.id');
        $this->assertDatabaseHas('events', [
            'id' => $eventId,
            'organizer_id' => $admin->id,
            'status' => EventStatus::PUBLISHED->value,
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $eventId,
            'name' => 'General',
            'capacity' => 20,
        ]);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_event_creation_normalizes_offset_timestamps_to_the_application_timezone(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $payload = $this->validEventPayload();
        $payload['start_at'] = '2030-01-03T18:00:00+04:00';
        $payload['end_at'] = '2030-01-03T20:00:00+04:00';
        $payload['ticket_types'][0]['sales_start_at'] = '2030-01-03T17:00:00+04:00';
        $payload['ticket_types'][0]['sales_end_at'] = '2030-01-03T19:00:00+04:00';

        $response = $this->postJson('/api/v1/events', $payload)
            ->assertCreated()
            ->assertJsonPath('data.attributes.start_at', '2030-01-03T14:00:00.000000Z');

        $event = Event::findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'start_at' => '2030-01-03 17:30:00',
            'end_at' => '2030-01-03 19:30:00',
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $event->id,
            'sales_start_at' => '2030-01-03 16:30:00',
            'sales_end_at' => '2030-01-03 18:30:00',
        ]);
    }

    public function test_event_creation_rejects_a_datetime_without_timezone_offset(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['start_at'] = '2030-01-03T18:00:00';

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.start_at.0',
                'The start at must be an ISO 8601 date-time with a timezone offset.'
            );

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_ticket_type_rejects_a_sales_datetime_without_timezone_offset(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0]['sales_start_at'] = '2030-01-03T18:00:00';

        $response = $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.0.sales_start_at');

        $this->assertSame(
            ['The ticket_types.0.sales_start_at must be an ISO 8601 date-time with a timezone offset.'],
            $response->json('errors.0.details.fields')['ticket_types.0.sales_start_at']
        );

        $this->assertDatabaseCount('events', 0);
    }

    public function test_new_event_cannot_reference_an_existing_ticket_type(): void
    {
        $existingTicket = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0]['id'] = $existingTicket->id;

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.0.id');

        $this->assertDatabaseCount('events', 1);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_new_event_rejects_a_nonexistent_ticket_type_id(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0]['id'] = 999999;

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.0.id');

        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_created_event_slug_gets_a_suffix_when_the_title_is_already_used(): void
    {
        $this->makeEvent(attributes: [
            'title' => 'Existing Community Concert',
            'slug' => 'community-concert',
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/events', $this->validEventPayload())
            ->assertCreated()
            ->assertJsonPath('data.attributes.slug', 'community-concert-1');
    }

    public function test_guest_cannot_create_event(): void
    {
        $this->postJson('/api/v1/events', [])->assertUnauthorized();
        $this->assertDatabaseCount('events', 0);
    }

    public function test_customer_cannot_create_event(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));

        $this->postJson('/api/v1/events', [])->assertForbidden();
        $this->assertDatabaseCount('events', 0);
    }

    public static function invalidRequiredFields(): array
    {
        return [
            'category missing' => [['category_id' => null], 'category_id'],
            'title missing' => [['title' => null], 'title'],
            'description missing' => [['description' => null], 'description'],
            'location missing' => [['location' => null], 'location'],
            'start missing' => [['start_at' => null], 'start_at'],
            'end missing' => [['end_at' => null], 'end_at'],
            'ticket types missing' => [['ticket_types' => null], 'ticket_types'],
        ];
    }

    #[DataProvider('invalidRequiredFields')]
    public function test_required_event_fields_are_validated(array $override, string $field): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));

        $this->postJson('/api/v1/events', array_replace($this->validEventPayload(), $override))
            ->assertUnprocessable()
            ->assertApiValidationErrors($field);

        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_inactive_category_is_not_accepted(): void
    {
        $category = $this->makeCategory(['is_active' => false]);
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));

        $this->postJson('/api/v1/events', $this->validEventPayload($category))
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'EVENT_CATEGORY_INACTIVE')
            ->assertJsonPath('errors.0.message', 'The selected event category is inactive.');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_event_start_must_be_future_and_end_after_start(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();

        $this->postJson('/api/v1/events', [
            ...$payload,
            'start_at' => now()->subMinute()->toISOString(),
        ])->assertUnprocessable()->assertApiValidationErrors('start_at');

        $this->postJson('/api/v1/events', [
            ...$payload,
            'end_at' => now()->addDays(9)->toISOString(),
        ])->assertUnprocessable()->assertApiValidationErrors('end_at');

        $this->assertDatabaseCount('events', 0);
    }

    public function test_ticket_type_payload_requires_a_valid_name_price_capacity_and_sales_window(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0] = $this->validTicketTypePayload([
            'name' => 'General',
            'price' => -5,
            'capacity' => 0,
            'sales_end_at' => now()->subDay()->toISOString(),
        ]);

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors([
                'ticket_types.0.price',
                'ticket_types.0.capacity',
                'ticket_types.0.sales_end_at',
            ]);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_ticket_type_names_must_be_unique_case_insensitively(): void
    {
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));
        $payload = $this->validEventPayload();
        $payload['ticket_types'][] = $this->validTicketTypePayload(['name' => 'general']);

        $this->postJson('/api/v1/events', $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.1.name');

        $this->assertDatabaseCount('events', 0);
    }
}

<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\EventSubmission;

class ReplaceEventTest extends EventTestCase
{
    public function test_admin_replaces_event_and_synchronizes_ticket_types(): void
    {
        $event = $this->makeEvent();
        $existing = $this->makeTicketType($event, ['name' => 'Old Type']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $payload = $this->validEventPayload();
        $payload['title'] = 'Replacement Concert';
        $payload['ticket_types'][0]['name'] = 'New Type';

        $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertOk()
            ->assertJsonPath('data.attributes.title', 'Replacement Concert')
            ->assertJsonPath('data.attributes.status', 'published')
            ->assertJsonFragment(['name' => 'New Type']);

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Replacement Concert']);
        $this->assertDatabaseHas('ticket_types', ['id' => $existing->id, 'is_active' => false]);
        $this->assertDatabaseHas('ticket_types', ['event_id' => $event->id, 'name' => 'New Type', 'is_active' => true]);
    }

    public function test_owner_organizer_replacement_creates_pending_update_and_does_not_change_live_event_or_ticket(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $originalTitle = $event->title;
        $ticket = $this->makeTicketType($event);
        $payload = $this->validEventPayload();
        $payload['title'] = 'Proposed Replacement';
        $payload['ticket_types'][0] = $this->validTicketTypePayload([
            'id' => $ticket->id,
            'name' => 'Proposed General',
            'price' => 1600,
        ]);
        $this->actingAs($owner);

        $response = $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertOk()
            ->assertJsonPath('message', 'Event changes submitted for review.')
            ->assertJsonPath('data.attributes.type', 'update')
            ->assertJsonPath('data.attributes.status', 'pending');

        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $this->assertSame('Proposed Replacement', $submission->snapshot['title']);
        $this->assertSame($originalTitle, $event->fresh()->title);
        $this->assertSame('General', $ticket->fresh()->name);
        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
    }

    public function test_guest_and_customer_cannot_replace_event(): void
    {
        $event = $this->makeEvent();
        $originalTitle = $event->title;
        $payload = $this->validEventPayload();

        $this->putJson("/api/v1/events/{$event->slug}", $payload)->assertUnauthorized();
        $this->actingAs($this->makeUser(UserRole::CUSTOMER));
        $this->putJson("/api/v1/events/{$event->slug}", $payload)->assertForbidden();
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_non_owner_organizer_cannot_replace_another_organizers_event(): void
    {
        $event = $this->makeEvent();
        $originalTitle = $event->title;
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));

        $this->putJson("/api/v1/events/{$event->slug}", $this->validEventPayload())->assertForbidden();
        $this->assertSame($originalTitle, $event->fresh()->title);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_replace_requires_all_event_fields_and_at_least_one_ticket_type(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->putJson("/api/v1/events/{$event->slug}", [])
            ->assertUnprocessable()
            ->assertApiValidationErrors([
                'category_id', 'title', 'description', 'location',
                'start_at', 'end_at', 'ticket_types',
            ]);
    }

    public function test_replace_rejects_event_datetime_without_timezone_offset(): void
    {
        $event = $this->makeEvent();
        $payload = $this->validEventPayload();
        $payload['start_at'] = '2030-01-03T18:00:00';
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.start_at.0',
                'The start at must be an ISO 8601 date-time with a timezone offset.'
            );
    }

    public function test_ticket_type_from_another_event_cannot_be_submitted_for_replacement(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $otherEvent = $this->makeEvent();
        $foreignTicket = $this->makeTicketType($otherEvent);
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0]['id'] = $foreignTicket->id;
        $this->actingAs($owner);

        $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'TICKET_TYPES_UNAVAILABLE')
            ->assertJsonPath('errors.0.message', 'One or more ticket types are unavailable for this event.');

        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_replacement_rejects_a_name_used_by_an_omitted_ticket_type(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event, ['name' => 'Reserved Name']);
        $payload = $this->validEventPayload();
        $payload['ticket_types'] = [
            $this->validTicketTypePayload([
                'id' => null,
                'name' => 'Reserved Name',
            ]),
        ];
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.0.name');

        $this->assertSame(
            ['Ticket type names must be unique within an event.'],
            $response->json('errors.0.details.fields')['ticket_types.0.name']
        );
        $this->assertDatabaseCount('ticket_types', 1);
        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticket->id,
            'name' => 'Reserved Name',
            'is_active' => true,
        ]);
    }

    public function test_admin_cannot_reduce_ticket_capacity_below_reserved_quantity_during_replacement(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event, [
            'capacity' => 10,
            'reserved_quantity' => 5,
        ]);
        $payload = $this->validEventPayload();
        $payload['ticket_types'][0] = $this->validTicketTypePayload([
            'id' => $ticket->id,
            'capacity' => 4,
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->putJson("/api/v1/events/{$event->slug}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'TICKET_CAPACITY_BELOW_RESERVED')
            ->assertJsonPath('errors.0.details.fields.ticket_types.0', 'Capacity cannot be lower than the number of reserved tickets.');

        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'capacity' => 10]);
        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => $event->title]);
    }

    public function test_admin_cannot_replace_cancelled_or_completed_event(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $event = $this->makeEvent(status: $status);
            $originalTitle = $event->title;
            $this->actingAs($admin);

            $this->putJson("/api/v1/events/{$event->slug}", $this->validEventPayload())
                ->assertConflict()
                ->assertJsonPath('errors.0.code', 'EVENT_NOT_EDITABLE')
                ->assertJsonPath('errors.0.details.fields.event.0', 'This event cannot be edited in its current status.');

            $this->assertSame($originalTitle, $event->fresh()->title);
        }
    }

    public function test_missing_event_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->putJson('/api/v1/events/missing-event', $this->validEventPayload())->assertNotFound();
    }
}

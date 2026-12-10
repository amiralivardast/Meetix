<?php

namespace Tests\Feature\Api\V1\Event;

use App\Actions\V1\Event\UpdateEvent;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class UpdateEventTest extends EventTestCase
{
    public function test_admin_action_rechecks_category_activity_before_reassigning_an_event(): void
    {
        $event = $this->makeEvent();
        $inactiveCategory = $this->makeCategory(['is_active' => false]);
        $admin = $this->makeUser(UserRole::ADMIN);

        try {
            $this->app->make(UpdateEvent::class)->execute(
                $admin,
                $event,
                ['category_id' => $inactiveCategory->id]
            );

            $this->fail('An event was reassigned to an inactive category.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_CATEGORY_INACTIVE, $exception->errorCode);
            $this->assertSame(422, $exception->errorCode->httpStatus());
        }

        $this->assertSame($event->category_id, $event->fresh()->category_id);
    }

    public function test_admin_can_partially_update_event_and_ticket_types(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'title' => 'Admin Updated Title',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'name' => 'General',
                'price' => 1700,
            ])],
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.title', 'Admin Updated Title')
            ->assertJsonPath('data.relationships.ticket_types.0.attributes.price', 1700);

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Admin Updated Title']);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'price' => 1700]);
    }

    public function test_admin_event_slug_ignores_its_current_value_but_avoids_another_events_slug(): void
    {
        $event = $this->makeEvent();
        $this->makeEvent(attributes: [
            'title' => 'Occupied Title',
            'slug' => 'occupied-title',
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", [
            'title' => 'Occupied Title',
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.slug', 'occupied-title-1');
    }

    public function test_owner_patch_to_published_event_creates_review_submission_without_changing_live_data(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $originalTitle = $event->title;
        $ticket = $this->makeTicketType($event);
        $this->actingAs($owner);

        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'title' => 'Organizer Proposed Title',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'name' => 'General',
                'price' => 1800,
            ])],
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Event changes submitted for review.')
            ->assertJsonPath('data.attributes.type', 'update')
            ->assertJsonPath('data.attributes.status', 'pending');

        $submission = EventSubmission::findOrFail($response->json('data.id'));
        $this->assertSame(EventSubmissionType::UPDATE, $submission->type);
        $this->assertSame($originalTitle, $event->fresh()->title);
        $this->assertSame(1000, $ticket->fresh()->price);
    }

    public function test_approved_organizer_title_change_updates_the_event_slug(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $this->actingAs($owner);

        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'title' => 'Organizer Proposed Title',
        ])->assertOk();

        $submissionUlid = $response->json('data.ulid');

        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->patchJson("/api/v1/admin/event-submissions/{$submissionUlid}/approve")
            ->assertOk();

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Organizer Proposed Title',
            'slug' => 'organizer-proposed-title',
        ]);
    }

    public function test_owner_patch_to_pending_create_updates_existing_submission_snapshot(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $originalTitle = $event->title;
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $this->actingAs($owner);

        $response = $this->patchJson("/api/v1/events/{$event->slug}", ['title' => 'Edited Pending Title'])
            ->assertOk()
            ->assertJsonPath('data.id', $submission->id)
            ->assertJsonPath('data.attributes.type', 'create');

        $this->assertDatabaseCount('event_submissions', 1);
        $this->assertSame('Edited Pending Title', EventSubmission::findOrFail($response->json('data.id'))->snapshot['title']);
        $this->assertSame($originalTitle, $event->fresh()->title);
    }

    public function test_owner_patch_to_rejected_event_resubmits_create_snapshot(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::REJECTED);
        $this->makeSubmission($event, $owner, EventSubmissionType::CREATE, EventSubmissionStatus::REJECTED);
        $this->actingAs($owner);

        $response = $this->patchJson("/api/v1/events/{$event->slug}", ['title' => 'Resubmitted Title'])
            ->assertOk()
            ->assertJsonPath('data.attributes.type', 'create')
            ->assertJsonPath('data.attributes.status', 'pending');

        $this->assertDatabaseCount('event_submissions', 2);
        $this->assertSame('Resubmitted Title', EventSubmission::findOrFail($response->json('data.id'))->snapshot['title']);
    }

    public function test_guest_customer_and_non_owner_organizer_cannot_patch_event(): void
    {
        $event = $this->makeEvent();
        $originalTitle = $event->title;
        $payload = ['title' => 'Unauthorized'];

        $this->patchJson("/api/v1/events/{$event->slug}", $payload)->assertUnauthorized();
        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->patchJson("/api/v1/events/{$event->slug}", $payload)->assertForbidden();
        }

        $this->assertSame($originalTitle, $event->fresh()->title);
        $this->assertDatabaseCount('event_submissions', 0);
    }

    public function test_patch_rejects_end_before_start_with_422(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", [
            'start_at' => now()->addDays(12)->toISOString(),
            'end_at' => now()->addDays(11)->toISOString(),
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.end_at.0', 'The end date must be after the start date.');

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
    }

    public function test_patch_rejects_malformed_event_dates_without_server_error(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", ['start_at' => 'not-a-date'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('start_at');

        $this->patchJson("/api/v1/events/{$event->slug}", ['end_at' => 'not-a-date'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('end_at');
    }

    public function test_patch_rejects_event_datetime_without_timezone_offset(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", [
            'start_at' => '2030-01-03T18:00:00',
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.start_at.0',
                'The start at must be an ISO 8601 date-time with a timezone offset.'
            );
    }

    public function test_organizer_cannot_edit_cancelled_or_completed_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $event = $this->makeEvent(owner: $owner, status: $status);
            $this->actingAs($owner);

            $this->patchJson("/api/v1/events/{$event->slug}", ['title' => 'Not editable'])
                ->assertConflict()
                ->assertJsonPath('errors.0.code', 'EVENT_NOT_EDITABLE')
                ->assertJsonPath('errors.0.details.fields.event.0', 'This event cannot be edited in its current status.');

            $this->assertNotSame('Not editable', $event->fresh()->title);
        }
    }

    public function test_admin_cannot_patch_cancelled_or_completed_event(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $event = $this->makeEvent(status: $status);
            $originalTitle = $event->title;
            $this->actingAs($admin);

            $this->patchJson("/api/v1/events/{$event->slug}", ['title' => 'Must stay unchanged'])
                ->assertConflict()
                ->assertJsonPath('errors.0.code', 'EVENT_NOT_EDITABLE')
                ->assertJsonPath('errors.0.details.fields.event.0', 'This event cannot be edited in its current status.');

            $this->assertSame($originalTitle, $event->fresh()->title);
        }
    }

    public function test_patch_requires_at_least_one_ticket_type_when_ticket_types_are_supplied(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", ['ticket_types' => []])
            ->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types');
    }

    public function test_patch_rejects_case_insensitive_duplicate_ticket_type_names(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'ticket_types' => [
                $this->validTicketTypePayload([
                    'id' => $ticket->id,
                    'name' => 'General',
                    'price' => 2000,
                ]),
                $this->validTicketTypePayload([
                    'id' => null,
                    'name' => 'general',
                ]),
            ],
        ]);
        $response->assertUnprocessable()
            ->assertApiValidationErrors('ticket_types.1.name');
        $this->assertSame(
            ['Ticket type names must be unique within an event.'],
            $response->json('errors.0.details.fields')['ticket_types.1.name']
        );

        $this->assertDatabaseCount('ticket_types', 1);
        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticket->id,
            'name' => 'General',
            'price' => 1000,
        ]);
    }

    public function test_patch_rejects_a_ticket_type_name_used_by_an_omitted_existing_type(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event, ['name' => 'Reserved Name']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->patchJson("/api/v1/events/{$event->slug}", [
            'ticket_types' => [
                $this->validTicketTypePayload([
                    'id' => null,
                    'name' => 'Reserved Name',
                ]),
            ],
        ])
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

    public function test_patch_does_not_deactivate_existing_ticket_types_when_ticket_types_are_omitted(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/events/{$event->slug}", ['title' => 'Only Event Fields Changed'])->assertOk();

        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'is_active' => true]);
    }

    public function test_missing_event_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson('/api/v1/events/missing-event', ['title' => 'Missing'])->assertNotFound();
    }
}

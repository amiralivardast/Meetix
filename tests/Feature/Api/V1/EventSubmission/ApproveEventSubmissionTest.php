<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;

class ApproveEventSubmissionTest extends EventSubmissionTestCase
{
    public function test_admin_cannot_approve_a_snapshot_using_an_inactive_category(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $inactiveCategory = $this->makeCategory(['is_active' => false]);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::CREATE,
            snapshot: $this->snapshot($event, [
                'category_id' => $inactiveCategory->id,
            ])
        );
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.category_id.0', 'The selected category is not active.');

        $this->assertSame($event->category_id, $event->fresh()->category_id);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::PENDING->value,
            'reviewed_by' => null,
        ]);
    }

    public function test_admin_approval_publishes_create_snapshot_and_persists_ticket_types(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $snapshot = $this->snapshot($event, [
            'title' => 'Approved title',
            'ticket_types' => [$this->validTicketTypePayload(['name' => 'Early Bird', 'price' => 750])],
        ]);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE, snapshot: $snapshot);
        $this->actingAs($admin);

        $response = $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk()
            ->assertJsonPath('message', 'Event submission approved successfully.')
            ->assertJsonPath('data.attributes.status', 'approved')
            ->assertJsonPath('data.relationships.reviewer.id', $admin->id);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => 'Approved title',
            'status' => EventStatus::PUBLISHED->value,
            'approved_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $event->id,
            'name' => 'Early Bird',
            'price' => 750,
        ]);
        $this->assertNotNull($response->json('data.attributes.reviewed_at'));
        $this->assertNotNull(EventSubmission::findOrFail($submission->id)->reviewed_at);
    }

    public function test_admin_approval_applies_update_snapshot_to_event_and_existing_tickets(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner);
        $ticket = $this->makeTicketType($event);
        $snapshot = $this->snapshot($event, [
            'title' => 'Approved update',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'name' => 'General',
                'price' => 1900,
            ])],
        ]);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE, snapshot: $snapshot);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")->assertOk();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => 'Approved update', 'status' => 'published']);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'price' => 1900, 'is_active' => true]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::APPROVED->value,
            'reviewed_by' => $admin->id,
        ]);
    }

    public function test_admin_cannot_approve_an_update_after_its_event_is_completed(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::COMPLETED);
        $ticket = $this->makeTicketType($event);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            snapshot: $this->snapshot($event, [
                'title' => 'Must remain unapplied',
                'ticket_types' => [$this->validTicketTypePayload([
                    'id' => $ticket->id,
                    'price' => 2500,
                ])],
            ])
        );
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.event.0', 'A completed event cannot be updated.');

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => $event->title,
            'status' => EventStatus::COMPLETED->value,
        ]);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'price' => 1000]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::PENDING->value,
            'reviewed_by' => null,
        ]);
    }

    public function test_approval_adds_a_suffix_if_the_snapshot_slug_was_taken_after_submission(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $this->makeEvent(attributes: [
            'title' => 'Occupied title',
            'slug' => 'occupied-title',
        ]);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::CREATE,
            snapshot: $this->snapshot($event, [
                'title' => 'Approved title',
                'slug' => 'occupied-title',
            ])
        );
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk();

        $this->assertSame('occupied-title-1', $event->fresh()->slug);
    }

    public function test_guest_customer_and_organizer_cannot_approve(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")->assertUnauthorized();
        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
                ->assertForbidden()
                ->assertJsonPath('message', 'You are not authorized to approve event submissions.');
        }

        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'pending']);
    }

    public function test_admin_cannot_approve_missing_or_already_reviewed_submission(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->patchJson('/api/v1/admin/event-submissions/01arz3ndektsv4rrffq69g5fav/approve')->assertNotFound();

        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner, status: EventSubmissionStatus::APPROVED);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.submission.0', 'This submission has already been reviewed.');
    }

    public function test_approval_that_would_reduce_reserved_capacity_is_rejected_atomically(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $ticket = $this->makeTicketType($event, ['capacity' => 10, 'reserved_quantity' => 5]);
        $snapshot = $this->snapshot($event, [
            'title' => 'Must not apply',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'capacity' => 4,
            ])],
        ]);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE, snapshot: $snapshot);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.ticket_types.0', 'Capacity cannot be lower than reserved quantity.');

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => $event->title, 'status' => 'published']);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'capacity' => 10]);
        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'pending', 'reviewed_by' => null]);
    }
}

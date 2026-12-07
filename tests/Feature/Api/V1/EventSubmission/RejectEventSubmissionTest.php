<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;

class RejectEventSubmissionTest extends EventSubmissionTestCase
{
    public function test_admin_rejecting_create_submission_rejects_event_and_records_reason_and_reviewer(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $reason = 'Event details need more information.';
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => $reason,
        ])
            ->assertOk()
            ->assertJsonPath('message', 'Event submission rejected successfully.')
            ->assertJsonPath('data.attributes.status', 'rejected')
            ->assertJsonPath('data.attributes.rejection_reason', $reason)
            ->assertJsonPath('data.relationships.reviewer.id', $admin->id);

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::REJECTED->value,
            'rejection_reason' => $reason,
        ]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::REJECTED->value,
            'rejection_reason' => $reason,
            'reviewed_by' => $admin->id,
        ]);
        $this->assertNotNull(EventSubmission::findOrFail($submission->id)->reviewed_at);
    }

    public function test_rejecting_update_submission_does_not_change_live_event_or_ticket_data(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $ticket = $this->makeTicketType($event);
        $snapshot = $this->snapshot($event, [
            'title' => 'Proposed title',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'price' => 2600,
            ])],
        ]);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE, snapshot: $snapshot);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'The proposed price is not acceptable.',
        ])->assertOk();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => $event->title, 'status' => 'published']);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'price' => 1000]);
        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'rejected']);
    }

    public function test_admin_can_reject_a_pending_update_for_a_completed_event_without_changing_the_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::COMPLETED);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            snapshot: $this->snapshot($event, ['title' => 'Proposed title'])
        );
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'The event is already completed.',
        ])->assertOk()->assertJsonPath('data.attributes.status', 'rejected');

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'title' => $event->title,
            'status' => EventStatus::COMPLETED->value,
        ]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::REJECTED->value,
        ]);
    }

    public function test_rejection_reason_is_required_string_and_has_length_limits(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $this->actingAs($admin);

        $invalidReasons = [
            [null, 'The rejection reason field is required.'],
            ['', 'The rejection reason field is required.'],
            ['bad', 'The rejection reason field must be at least 5 characters.'],
            [str_repeat('x', 2001), 'The rejection reason field must not be greater than 2000 characters.'],
            [123, 'The rejection reason field must be a string.'],
        ];

        foreach ($invalidReasons as [$reason, $message]) {
            $owner = $this->makeUser(UserRole::ORGANIZER);
            $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
            $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);

            $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
                'rejection_reason' => $reason,
            ])
                ->assertUnprocessable()
                ->assertJsonPath('errors.rejection_reason.0', $message);

            $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'pending']);
            $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => 'pending']);
        }
    }

    public function test_guest_gets_unauthorized_and_non_admin_gets_authorization_error_before_validation(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [])->assertUnauthorized();

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [])
                ->assertForbidden()
                ->assertJsonPath('message', 'You are not authorized to reject event submissions.');
        }

        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'pending']);
    }

    public function test_admin_cannot_reject_missing_or_already_reviewed_submission(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->patchJson('/api/v1/admin/event-submissions/01arz3ndektsv4rrffq69g5fav/reject', [
            'rejection_reason' => 'Valid rejection reason.',
        ])->assertNotFound();

        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner, status: EventSubmissionStatus::REJECTED);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'Another rejection reason.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.submission.0', 'This submission has already been reviewed.');
    }

    public function test_cancelled_submission_cannot_be_rejected(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::CANCELLED);
        $submission = $this->makeSubmission($event, $owner, status: EventSubmissionStatus::CANCELLED);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'Cannot reject after cancellation.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.submission.0', 'This submission was cancelled with its event.');
    }
}

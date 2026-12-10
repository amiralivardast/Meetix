<?php

namespace Tests\Feature\Api\V1\EventSubmission;

use App\Actions\V1\Event\ReviewEvent;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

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
            ->assertJsonPath('errors.0.code', 'EVENT_CATEGORY_INACTIVE')
            ->assertJsonPath('errors.0.details.fields.category_id.0', 'The selected event category is inactive.');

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

    public function test_admin_cannot_approve_their_own_pending_event_submission(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $admin, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $admin, EventSubmissionType::CREATE);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertForbidden()
            ->assertJsonPath('errors.0.code', 'EVENT_SELF_APPROVAL_FORBIDDEN')
            ->assertJsonPath('errors.0.message', 'You cannot approve your own event submission.');

        $this->assertSame(EventStatus::PENDING, $event->fresh()->status);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::PENDING->value,
            'reviewed_by' => null,
            'reviewed_at' => null,
        ]);
    }

    public function test_review_action_also_rejects_self_approval_without_http_policy(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $admin, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $admin, EventSubmissionType::CREATE);

        try {
            $this->app->make(ReviewEvent::class)->execute($submission, $admin, true);
            $this->fail('The action should reject self-approval.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::EVENT_SELF_APPROVAL_FORBIDDEN, $exception->errorCode);
        }

        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
    }

    public static function startedEventOffsets(): array
    {
        return [
            'start time has passed' => [-1],
            'start time is exactly now' => [0],
        ];
    }

    public function test_admin_cannot_approve_when_event_end_time_has_arrived_even_if_start_is_in_the_future(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(
            owner: $owner,
            status: EventStatus::PENDING,
            attributes: [
                'start_at' => now()->addHour(),
                'end_at' => now(),
            ]
        );
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_SUBMISSION_NOT_ACTIONABLE')
            ->assertJsonPath('errors.0.message', 'This event submission can no longer be reviewed.');

        $this->assertSame(EventStatus::PENDING, $event->fresh()->status);
        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
    }

    #[DataProvider('startedEventOffsets')]
    public function test_admin_cannot_approve_after_or_at_event_start(int $offsetSeconds): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(
            owner: $owner,
            status: EventStatus::PENDING,
            attributes: [
                'start_at' => now()->addSeconds($offsetSeconds),
                'end_at' => now()->addHours(2),
            ]
        );
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_SUBMISSION_NOT_ACTIONABLE')
            ->assertJsonPath('errors.0.message', 'This event submission can no longer be reviewed.');

        $this->assertSame(EventStatus::PENDING, $event->fresh()->status);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::PENDING->value,
            'reviewed_by' => null,
        ]);
    }

    public function test_admin_cannot_approve_an_update_after_its_proposed_start_time(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, attributes: [
            'start_at' => now()->addDays(10),
            'end_at' => now()->addDays(10)->addHour(),
        ]);
        $originalStartAt = $event->start_at->toISOString();
        $originalEndAt = $event->end_at->toISOString();

        $response = $this->actingAs($owner)
            ->patchJson("/api/v1/events/{$event->slug}", [
                'start_at' => now()->addDays(2)->toISOString(),
                'end_at' => now()->addDays(4)->toISOString(),
            ])
            ->assertOk();
        $submission = EventSubmission::findOrFail($response->json('data.id'));

        $this->travelTo(Carbon::parse('2026-12-11 10:00:00'));
        $this->actingAs($admin)
            ->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_SUBMISSION_NOT_ACTIONABLE')
            ->assertJsonPath(
                'errors.0.message',
                'This event submission can no longer be reviewed.'
            );

        $this->assertSame($originalStartAt, $event->fresh()->start_at->toISOString());
        $this->assertSame($originalEndAt, $event->fresh()->end_at->toISOString());
        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
    }

    public function test_admin_may_reject_a_submission_after_the_event_has_started(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(
            owner: $owner,
            status: EventStatus::PENDING,
            attributes: [
                'start_at' => now()->subMinute(),
                'end_at' => now()->addHour(),
            ]
        );
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'The event has already started.',
        ])->assertOk();

        $this->assertSame(EventSubmissionStatus::REJECTED, $submission->fresh()->status);
        $this->assertSame(EventStatus::REJECTED, $event->fresh()->status);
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
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_SUBMISSION_NOT_ACTIONABLE');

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
                ->assertJsonPath('errors.0.message', 'You are not authorized to approve event submissions.');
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
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_SUBMISSION_NOT_ACTIONABLE');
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
            ->assertJsonPath('errors.0.code', 'TICKET_CAPACITY_BELOW_RESERVED')
            ->assertJsonPath('errors.0.details.fields.ticket_types.0', 'Capacity cannot be lower than the number of reserved tickets.');

        $this->assertDatabaseHas('events', ['id' => $event->id, 'title' => $event->title, 'status' => 'published']);
        $this->assertDatabaseHas('ticket_types', ['id' => $ticket->id, 'capacity' => 10]);
        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'pending', 'reviewed_by' => null]);
    }

    public function test_approval_rejects_duplicate_image_ids_in_the_submission_snapshot(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner);
        $image = $this->makeEventImage($event, 0);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            snapshot: $this->snapshot($event, [
                'images' => [$image->ulid, $image->ulid],
            ])
        );
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'DUPLICATE_SUBMISSION_IMAGES');

        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
        $this->assertDatabaseHas('event_images', ['id' => $image->id]);
    }

    public function test_approval_rejects_image_ids_that_are_not_available_to_the_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            snapshot: $this->snapshot($event, [
                'images' => ['01arz3ndektsv4rrffq69g5fav'],
            ])
        );
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'SUBMISSION_IMAGES_UNAVAILABLE');

        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
        $this->assertDatabaseCount('event_images', 0);
    }
}

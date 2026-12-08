<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use PHPUnit\Framework\Attributes\DataProvider;

class DeleteEventTest extends EventTestCase
{
    public function test_admin_cancels_event_without_deleting_event_or_ticket_types(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/events/{$event->slug}")
            ->assertOk()
            ->assertJsonPath('message', 'Event cancelled successfully.');

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::CANCELLED->value,
        ]);
        $this->assertModelExists($ticket);
    }

    public function test_event_owner_can_cancel_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $this->actingAs($owner);

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::CANCELLED->value]);
    }

    public function test_cancellation_preserves_bookings_and_ticket_types(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $booking = new Booking;
        $booking->user_id = $this->makeUser(UserRole::CUSTOMER)->id;
        $booking->event_id = $event->id;
        $booking->booking_number = 'CANCEL-BOOKING-'.$event->id;
        $booking->total_amount = 1000;
        $booking->save();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->assertModelExists($event->fresh());
        $this->assertModelExists($ticket);
        $this->assertModelExists($booking);
    }

    public function test_cancellation_revokes_active_tickets_but_preserves_used_tickets_and_bookings(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = new Booking;
        $booking->user_id = $customer->id;
        $booking->event_id = $event->id;
        $booking->booking_number = 'CANCEL-TICKETS-'.$event->id;
        $booking->total_amount = 2000;
        $booking->status = 'confirmed';
        $booking->save();
        $item = $booking->items()->create([
            'ticket_type_id' => $ticketType->id,
            'quantity' => 2,
            'unit_price' => $ticketType->price,
            'subtotal' => $ticketType->price * 2,
        ]);
        $activeTicket = $item->tickets()->make([
            'attendee_name' => $customer->name,
            'attendee_email' => $customer->email,
        ]);
        $activeTicket->forceFill([
            'ticket_code' => 'ACTIVE-TICKET-'.$event->id,
            'status' => TicketStatus::ACTIVE,
        ])->save();
        $usedTicket = $item->tickets()->make([
            'attendee_name' => $customer->name,
            'attendee_email' => $customer->email,
        ]);
        $usedTicket->forceFill([
            'ticket_code' => 'USED-TICKET-'.$event->id,
            'status' => TicketStatus::USED,
            'checked_in_at' => now()->subMinute(),
        ])->save();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->assertSame(TicketStatus::CANCELLED, $activeTicket->fresh()->status);
        $this->assertSame(TicketStatus::USED, $usedTicket->fresh()->status);
        $this->assertModelExists($booking->fresh());
        $this->assertDatabaseCount('tickets', 2);
    }

    public function test_cancellation_preserves_event_submission_history(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::UPDATE);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::CANCELLED->value]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => 'cancelled',
        ]);
        $this->assertNotNull($submission->fresh()->cancelled_at);
    }

    public function test_cancellation_preserves_an_already_approved_submission(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $admin = $this->makeUser(UserRole::ADMIN);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::CREATE
        );
        $this->actingAs($admin);

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertOk();
        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->assertDatabaseHas('events', [
            'id' => $event->id,
            'status' => EventStatus::CANCELLED->value,
        ]);
        $this->assertDatabaseHas('event_submissions', [
            'id' => $submission->id,
            'status' => EventSubmissionStatus::APPROVED->value,
            'reviewed_by' => $admin->id,
        ]);
    }

    public function test_cancelled_event_cannot_be_approved_from_an_existing_pending_submission(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, EventSubmissionType::CREATE);
        $this->actingAs($owner);
        $this->deleteJson("/api/v1/events/{$event->slug}")->assertOk();

        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/approve")
            ->assertUnprocessable()
            ->assertJsonPath('errors.submission.0', 'This submission was cancelled with its event.');

        $this->patchJson("/api/v1/admin/event-submissions/{$submission->ulid}/reject", [
            'rejection_reason' => 'Event was cancelled by its organizer.',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.submission.0', 'This submission was cancelled with its event.');

        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::CANCELLED->value]);
        $this->assertDatabaseHas('event_submissions', ['id' => $submission->id, 'status' => 'cancelled']);
    }

    public function test_completed_event_cannot_be_cancelled(): void
    {
        $event = $this->makeEvent(status: EventStatus::COMPLETED);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson("/api/v1/events/{$event->slug}")
            ->assertUnprocessable()
            ->assertJsonPath('errors.event.0', 'Completed events cannot be cancelled.');

        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::COMPLETED->value]);
    }

    public function test_guest_cannot_cancel_event(): void
    {
        $event = $this->makeEvent();

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertUnauthorized();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::PUBLISHED->value]);
    }

    public static function rolesThatCannotDelete(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'unrelated organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('rolesThatCannotDelete')]
    public function test_customer_and_non_owner_organizer_cannot_cancel_event(UserRole $role): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser($role));

        $this->deleteJson("/api/v1/events/{$event->slug}")->assertForbidden();
        $this->assertDatabaseHas('events', ['id' => $event->id, 'status' => EventStatus::PUBLISHED->value]);
    }

    public function test_missing_event_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->deleteJson('/api/v1/events/missing-event')->assertNotFound();
    }
}

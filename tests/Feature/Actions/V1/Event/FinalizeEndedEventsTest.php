<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Models\EventSubmission;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\V1\Booking\BookingTestCase;

class FinalizeEndedEventsTest extends BookingTestCase
{
    public function test_ended_unpublished_event_and_pending_create_submission_are_cancelled(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(
            organizer: $owner,
            status: EventStatus::PENDING,
            attributes: [
                'start_at' => now()->subHours(2),
                'end_at' => now(),
            ]
        );
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $submission = $this->makePendingSubmission($event->id, $owner->id, EventSubmissionType::CREATE);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]]
        );

        $this->artisan('events:finalize-ended')->assertSuccessful();

        $this->assertSame(EventStatus::CANCELLED, $event->fresh()->status);
        $this->assertSame(EventSubmissionStatus::CANCELLED, $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->cancelled_at);
        $this->assertNull($submission->fresh()->reviewed_at);
        $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_ended_published_event_completes_and_cancels_pending_update_and_bookings(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(
            organizer: $owner,
            status: EventStatus::PUBLISHED,
            attributes: [
                'start_at' => now()->subHours(2),
                'end_at' => now(),
            ]
        );
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $submission = $this->makePendingSubmission($event->id, $owner->id, EventSubmissionType::UPDATE);
        $pendingBooking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->addHour()
        );
        $confirmedBooking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 3]],
            status: BookingStatus::CONFIRMED
        );

        $this->artisan('events:finalize-ended')->assertSuccessful();

        $this->assertSame(EventStatus::COMPLETED, $event->fresh()->status);
        $this->assertSame(EventSubmissionStatus::CANCELLED, $submission->fresh()->status);
        $this->assertNotNull($submission->fresh()->cancelled_at);
        $this->assertSame(BookingStatus::CANCELLED, $pendingBooking->fresh()->status);
        $this->assertNotNull($pendingBooking->fresh()->cancelled_at);
        $this->assertSame(BookingStatus::CONFIRMED, $confirmedBooking->fresh()->status);
        $this->assertSame(3, $ticketType->fresh()->reserved_quantity);
    }

    public function test_event_ending_in_the_future_keeps_its_status_submissions_and_bookings(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(
            organizer: $owner,
            status: EventStatus::PUBLISHED,
            attributes: [
                'start_at' => now()->subHour(),
                'end_at' => now()->addSecond(),
            ]
        );
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $submission = $this->makePendingSubmission($event->id, $owner->id, EventSubmissionType::UPDATE);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->addHour()
        );

        $this->artisan('events:finalize-ended')->assertSuccessful();

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
        $this->assertSame(EventSubmissionStatus::PENDING, $submission->fresh()->status);
        $this->assertNull($submission->fresh()->cancelled_at);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_finalized_event_is_not_modified_again_by_a_later_scheduler_run(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent(
            status: EventStatus::PUBLISHED,
            attributes: [
                'start_at' => now()->subHour(),
                'end_at' => now(),
            ]
        );

        $this->artisan('events:finalize-ended')->assertSuccessful();
        $completedAt = $event->fresh()->updated_at->toISOString();

        $this->travel(1)->seconds();
        $this->artisan('events:finalize-ended')->assertSuccessful();

        $this->assertSame(EventStatus::COMPLETED, $event->fresh()->status);
        $this->assertSame($completedAt, $event->fresh()->updated_at->toISOString());
    }

    public function test_already_final_or_rejected_events_keep_their_status(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $events = [];

        foreach ([EventStatus::REJECTED, EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $events[] = $this->makeEvent(
                status: $status,
                attributes: [
                    'start_at' => now()->subHours(2),
                    'end_at' => now()->subHour(),
                ]
            );
        }

        $this->artisan('events:finalize-ended')->assertSuccessful();

        foreach ($events as $event) {
            $this->assertSame($event->status, $event->fresh()->status);
        }
    }

    private function makePendingSubmission(
        int $eventId,
        int $submitterId,
        EventSubmissionType $type
    ): EventSubmission {
        return EventSubmission::query()->create([
            'event_id' => $eventId,
            'submitted_by' => $submitterId,
            'type' => $type,
            'status' => EventSubmissionStatus::PENDING,
            'snapshot' => [],
            'submitted_at' => now(),
        ]);
    }
}

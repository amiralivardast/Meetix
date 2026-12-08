<?php

namespace Tests\Feature\Actions\V1\Booking;

use App\Actions\V1\Booking\IssueTicketsForConfirmedBooking;
use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Tests\Feature\Api\V1\Booking\BookingTestCase;

class IssueTicketsForConfirmedBookingTest extends BookingTestCase
{
    public function test_it_issues_one_ticket_per_seat_with_the_purchasers_details(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $firstType = $this->makeTicketType($event);
        $secondType = $this->makeTicketType($event, ['name' => 'Balcony']);
        $booking = $this->makeBooking($customer, $event, [
            ['ticket_type' => $firstType, 'quantity' => 2],
            ['ticket_type' => $secondType, 'quantity' => 1],
        ], BookingStatus::CONFIRMED);

        $tickets = app(IssueTicketsForConfirmedBooking::class)->execute($booking);

        $this->assertCount(3, $tickets);
        $this->assertDatabaseCount('tickets', 3);
        $this->assertSame([$customer->name], $tickets->pluck('attendee_name')->unique()->values()->all());
        $this->assertSame([$customer->email], $tickets->pluck('attendee_email')->unique()->values()->all());
        $this->assertSame([TicketStatus::ACTIVE], $tickets->pluck('status')->unique()->all());
        $this->assertCount(3, $tickets->pluck('ticket_code')->unique());

        foreach ($tickets as $ticket) {
            $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $ticket->ticket_code);
            $this->assertNotNull($ticket->bookingItem);
        }
    }

    public function test_repeating_ticket_issuance_is_idempotent(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($this->makeUser(UserRole::CUSTOMER), $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]], BookingStatus::CONFIRMED);
        $action = app(IssueTicketsForConfirmedBooking::class);

        $firstResult = $action->execute($booking);
        $secondResult = $action->execute($booking);

        $this->assertCount(2, $firstResult);
        $this->assertSame($firstResult->pluck('ticket_code')->all(), $secondResult->pluck('ticket_code')->all());
        $this->assertDatabaseCount('tickets', 2);
    }

    public static function statusesThatCannotReceiveTickets(): array
    {
        return [
            'pending' => [BookingStatus::PENDING],
            'cancelled' => [BookingStatus::CANCELLED],
            'expired' => [BookingStatus::EXPIRED],
        ];
    }

    #[DataProvider('statusesThatCannotReceiveTickets')]
    public function test_only_confirmed_bookings_can_receive_tickets(BookingStatus $status): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($this->makeUser(UserRole::CUSTOMER), $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], $status);

        try {
            app(IssueTicketsForConfirmedBooking::class)->execute($booking);
            $this->fail('Issuing tickets for a non-confirmed booking should fail.');
        } catch (ConflictHttpException $exception) {
            $this->assertSame('Tickets can only be issued for a confirmed booking.', $exception->getMessage());
        }

        $this->assertDatabaseCount('tickets', 0);
    }

    public static function unavailableEventStates(): array
    {
        return [
            'cancelled' => [EventStatus::CANCELLED, now()->addDay()],
            'completed' => [EventStatus::COMPLETED, now()->addDay()],
            'ended' => [EventStatus::PUBLISHED, now()->subSecond()],
        ];
    }

    #[DataProvider('unavailableEventStates')]
    public function test_it_does_not_issue_new_tickets_for_unavailable_or_ended_events(
        EventStatus $eventStatus,
        mixed $endAt
    ): void {
        $event = $this->makeEvent(status: $eventStatus, attributes: ['end_at' => $endAt]);
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($this->makeUser(UserRole::CUSTOMER), $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], BookingStatus::CONFIRMED);

        try {
            app(IssueTicketsForConfirmedBooking::class)->execute($booking);
            $this->fail('Issuance should fail for an unavailable or ended event.');
        } catch (ConflictHttpException $exception) {
            $this->assertSame('Tickets cannot be issued for an unavailable or ended event.', $exception->getMessage());
        }

        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_it_resumes_partial_issuance_without_replacing_existing_ticket_codes(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 3,
        ]], BookingStatus::CONFIRMED);
        $item = $booking->items()->firstOrFail();
        $existing = $item->tickets()->make([
            'attendee_name' => $customer->name,
            'attendee_email' => $customer->email,
        ]);
        $existing->forceFill([
            'ticket_code' => 'EXISTING-TICKET-CODE',
            'status' => TicketStatus::ACTIVE,
        ])->save();

        $tickets = app(IssueTicketsForConfirmedBooking::class)->execute($booking);

        $this->assertCount(3, $tickets);
        $this->assertContains('EXISTING-TICKET-CODE', $tickets->pluck('ticket_code')->all());
        $this->assertDatabaseCount('tickets', 3);
    }

    public function test_it_rejects_a_confirmed_booking_without_items(): void
    {
        $event = $this->makeEvent();
        $booking = $this->makeBooking($this->makeUser(UserRole::CUSTOMER), $event, [], BookingStatus::CONFIRMED);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A confirmed booking must contain at least one item.');

        app(IssueTicketsForConfirmedBooking::class)->execute($booking);
    }

    public function test_it_rejects_more_existing_tickets_than_the_reserved_quantity(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], BookingStatus::CONFIRMED);
        $item = $booking->items()->firstOrFail();

        foreach (['TICKET-ONE', 'TICKET-TWO'] as $code) {
            $ticket = $item->tickets()->make([
                'attendee_name' => $customer->name,
                'attendee_email' => $customer->email,
            ]);
            $ticket->forceFill([
                'ticket_code' => $code,
                'status' => TicketStatus::ACTIVE,
            ])->save();
        }

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The booking contains more tickets than reserved seats.');

        app(IssueTicketsForConfirmedBooking::class)->execute($booking);
    }
}

<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class CancelBookingTest extends BookingTestCase
{
    public function test_customer_cancels_own_pending_booking_and_inventory_is_released(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 3,
        ]]);
        $payment = $this->makePendingPayment($booking);

        $this->actingAs($customer)
            ->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertOk()
            ->assertJsonPath('message', 'Booking cancelled successfully.')
            ->assertJsonPath('data.attributes.status', BookingStatus::CANCELLED->value);

        $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
        $this->assertSame(
            'Booking was cancelled before payment was completed.',
            $payment->fresh()->failure_reason
        );
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
        $this->assertDatabaseCount('booking_items', 1);
    }

    public function test_admin_can_cancel_another_customers_pending_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]]
        );

        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertOk()
            ->assertJsonPath('data.attributes.status', BookingStatus::CANCELLED->value);

        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_expired_pending_booking_returns_409_and_releases_capacity(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking(
            $customer,
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->subSecond()
        );

        $this->actingAs($customer)
            ->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'BOOKING_NOT_CANCELLABLE')
            ->assertJsonPath('errors.0.details.data.attributes.status', BookingStatus::EXPIRED->value);

        $this->assertSame(BookingStatus::EXPIRED, $booking->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_cancellation_after_event_end_cancels_every_pending_booking_and_returns_409(): void
    {
        $this->travelTo(now()->startOfSecond());
        $event = $this->makeEvent(attributes: [
            'start_at' => now()->subHours(2),
            'end_at' => now()->subSecond(),
        ]);
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $firstCustomer = $this->makeUser(UserRole::CUSTOMER);
        $secondCustomer = $this->makeUser(UserRole::CUSTOMER);
        $firstBooking = $this->makeBooking($firstCustomer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]]);
        $secondBooking = $this->makeBooking($secondCustomer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->actingAs($firstCustomer)
            ->patchJson("/api/v1/bookings/{$firstBooking->booking_number}/cancel")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'BOOKING_NOT_CANCELLABLE')
            ->assertJsonPath('errors.0.details.data.attributes.status', BookingStatus::CANCELLED->value);

        $this->assertSame(BookingStatus::CANCELLED, $firstBooking->fresh()->status);
        $this->assertSame(BookingStatus::CANCELLED, $secondBooking->fresh()->status);
        $this->assertNotNull($firstBooking->fresh()->cancelled_at);
        $this->assertNotNull($secondBooking->fresh()->cancelled_at);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public static function statusesThatCannotBeCancelled(): array
    {
        return [
            'already confirmed' => [BookingStatus::CONFIRMED],
            'already cancelled' => [BookingStatus::CANCELLED],
            'already expired' => [BookingStatus::EXPIRED],
        ];
    }

    #[DataProvider('statusesThatCannotBeCancelled')]
    public function test_non_pending_bookings_return_409_without_inventory_changes(BookingStatus $status): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]], status: $status);

        $this->actingAs($customer)
            ->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertConflict();

        $this->assertSame($status, $booking->fresh()->status);
        $this->assertSame(
            $status === BookingStatus::CONFIRMED ? 2 : 0,
            $ticketType->fresh()->reserved_quantity
        );
    }

    public static function rolesThatCannotCancelAnotherCustomersBooking(): array
    {
        return [
            'another customer' => [UserRole::CUSTOMER],
            'event organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('rolesThatCannotCancelAnotherCustomersBooking')]
    public function test_non_owner_and_non_admin_roles_receive_403(UserRole $role): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 1]]
        );

        $this->actingAs($this->makeUser($role))
            ->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertForbidden();

        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public function test_guest_receives_401(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $booking = $this->makeBooking(
            $this->makeUser(UserRole::CUSTOMER),
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 1]]
        );

        $this->patchJson("/api/v1/bookings/{$booking->booking_number}/cancel")
            ->assertUnauthorized();
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
    }

    public function test_unknown_booking_number_returns_404(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN))
            ->patchJson('/api/v1/bookings/01J00000000000000000000000/cancel')
            ->assertNotFound();
    }
}

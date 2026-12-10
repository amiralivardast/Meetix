<?php

namespace Tests\Feature\Api\V1\Payment;

use App\Actions\V1\Booking\CreateMockPayment;
use App\Actions\V1\Booking\IssueTicketsForConfirmedBooking;
use App\Enums\BookingStatus;
use App\Enums\PaymentStatus;
use App\Enums\TicketStatus;
use App\Enums\UserRole;
use App\Models\Payment;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\Booking\BookingTestCase;

class MockPaymentTest extends BookingTestCase
{
    public function test_confirmed_booking_cannot_issue_tickets_without_verified_contact(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], BookingStatus::CONFIRMED);
        $customer->forceFill(['email_verified_at' => null])->save();

        $this->assertDatabaseCount('tickets', 0);
        try {
            app(IssueTicketsForConfirmedBooking::class)->execute($booking);
            $this->fail('Ticket issuance should fail when contact verification is missing.');
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::CONTACT_NOT_VERIFIED, $exception->errorCode);
        }
    }

    public function test_customer_without_verified_contact_cannot_create_payment(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $customer->forceFill(['email_verified_at' => null])->save();

        $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'CONTACT_NOT_VERIFIED');

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public function test_payment_success_is_rejected_if_verified_contact_is_removed_after_payment_creation(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = $this->createMockPayment($customer, $booking->booking_number);
        $customer->forceFill(['email_verified_at' => null])->save();

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'CONTACT_NOT_VERIFIED');

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public function test_customer_creates_one_pending_mock_payment_for_their_pending_booking(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]]);

        $firstResponse = $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertCreated()
            ->assertJsonPath('data.attributes.amount', $booking->total_amount)
            ->assertJsonPath('data.attributes.method', 'mock')
            ->assertJsonPath('data.attributes.status', PaymentStatus::PENDING->value)
            ->assertJsonPath('data.relationships.booking.booking_number', $booking->booking_number);

        $transactionId = $firstResponse->json('data.attributes.transaction_id');
        $this->assertMatchesRegularExpression('/^MOCK-[0-9A-HJKMNP-TV-Z]{26}$/', $transactionId);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseHas('payments', [
            'booking_id' => $booking->id,
            'amount' => $booking->total_amount,
            'method' => 'mock',
            'status' => 'pending',
        ]);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
        $this->assertDatabaseCount('tickets', 0);

        $this->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertCreated()
            ->assertJsonPath('data.attributes.transaction_id', $transactionId);

        $this->assertDatabaseCount('payments', 1);
    }

    public function test_successful_mock_payment_confirms_booking_and_issues_each_ticket_once(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 3,
        ]]);
        $payment = $this->createMockPayment($customer, $booking->booking_number);

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )
            ->assertOk()
            ->assertJsonPath('data.attributes.status', PaymentStatus::SUCCESSFUL->value)
            ->assertJsonPath('data.attributes.amount', $booking->total_amount)
            ->assertJsonPath('data.relationships.booking.status', BookingStatus::CONFIRMED->value);

        $this->assertSame(BookingStatus::CONFIRMED, $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->confirmed_at);
        $this->assertSame(PaymentStatus::SUCCESSFUL, $payment->fresh()->status);
        $this->assertNotNull($payment->fresh()->paid_at);
        $this->assertSame(3, $booking->items()->firstOrFail()->tickets()->count());
        $this->assertSame(3, $booking->items()->firstOrFail()->tickets()->where('status', TicketStatus::ACTIVE)->count());
        $this->assertSame(3, $ticketType->fresh()->reserved_quantity);

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )->assertConflict();

        $this->assertSame(3, $booking->items()->firstOrFail()->tickets()->count());
    }

    public function test_failed_mock_payment_cancels_booking_and_releases_inventory(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 2,
        ]]);
        $payment = $this->createMockPayment($customer, $booking->booking_number);

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => false]
        )
            ->assertOk()
            ->assertJsonPath('data.attributes.status', PaymentStatus::FAILED->value)
            ->assertJsonPath('data.attributes.failure_reason', 'Mock payment was declined.')
            ->assertJsonPath('data.relationships.booking.status', BookingStatus::CANCELLED->value);

        $this->assertSame(BookingStatus::CANCELLED, $booking->fresh()->status);
        $this->assertNotNull($booking->fresh()->cancelled_at);
        $this->assertSame(PaymentStatus::FAILED, $payment->fresh()->status);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
        $this->assertDatabaseCount('tickets', 0);
    }

    public static function unpayableBookingStatuses(): array
    {
        return [
            'confirmed' => [BookingStatus::CONFIRMED],
            'cancelled' => [BookingStatus::CANCELLED],
            'expired' => [BookingStatus::EXPIRED],
        ];
    }

    #[DataProvider('unpayableBookingStatuses')]
    public function test_payment_creation_returns_409_for_non_pending_bookings(BookingStatus $status): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], $status);

        $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertConflict();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_expired_pending_booking_cannot_start_payment(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]], expiresAt: now()->subSecond());

        $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertConflict();

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
    }

    public function test_expired_pending_booking_cannot_complete_a_payment(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = $this->createMockPayment($customer, $booking->booking_number);
        $booking->update(['expires_at' => now()->subSecond()]);

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )->assertConflict();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertDatabaseCount('tickets', 0);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public function test_simulation_requires_an_explicit_boolean_result(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = $this->createMockPayment($customer, $booking->booking_number);
        $uri = "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate";

        $this->actingAs($customer)->patchJson($uri)
            ->assertUnprocessable()
            ->assertApiValidationErrors('succeeds');
        $this->patchJson($uri, ['succeeds' => 'not-a-boolean'])
            ->assertUnprocessable()
            ->assertApiValidationErrors('succeeds');

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public static function rolesThatCannotPay(): array
    {
        return [
            'another customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('rolesThatCannotPay')]
    public function test_non_owners_and_non_customers_cannot_create_or_simulate_payment(UserRole $role): void
    {
        $owner = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($owner, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = $this->createMockPayment($owner, $booking->booking_number);
        $intruder = $this->makeUser($role);
        $this->actingAs($intruder)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertForbidden();
        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )->assertForbidden();

        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
        $this->assertSame(1, $ticketType->fresh()->reserved_quantity);
    }

    public function test_guest_cannot_create_or_simulate_payment(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = app(CreateMockPayment::class)->execute($booking);
        $uri = "/api/v1/bookings/{$booking->booking_number}/payments";

        $this->postJson($uri)->assertUnauthorized();
        $this->patchJson("{$uri}/{$payment->transaction_id}/simulate", ['succeeds' => true])->assertUnauthorized();
    }

    public function test_payment_from_another_booking_cannot_be_simulated(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $firstBooking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $secondBooking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);
        $payment = $this->createMockPayment($customer, $secondBooking->booking_number);

        $this->actingAs($customer)->patchJson(
            "/api/v1/bookings/{$firstBooking->booking_number}/payments/{$payment->transaction_id}/simulate",
            ['succeeds' => true]
        )->assertConflict();

        $this->assertSame(BookingStatus::PENDING, $firstBooking->fresh()->status);
        $this->assertSame(BookingStatus::PENDING, $secondBooking->fresh()->status);
        $this->assertSame(PaymentStatus::PENDING, $payment->fresh()->status);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_unknown_booking_or_payment_returns_404(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $this->actingAs($customer)
            ->postJson('/api/v1/bookings/01J00000000000000000000000/payments')
            ->assertNotFound();

        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->patchJson(
            "/api/v1/bookings/{$booking->booking_number}/payments/MOCK-01J00000000000000000000000/simulate",
            ['succeeds' => true]
        )->assertNotFound();
    }

    public function test_mock_payment_routes_are_unavailable_outside_local_and_testing(): void
    {
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $booking = $this->makeBooking($customer, $event, [[
            'ticket_type' => $ticketType,
            'quantity' => 1,
        ]]);

        $this->app->instance('env', 'production');
        $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$booking->booking_number}/payments")
            ->assertForbidden();

        $this->assertDatabaseCount('payments', 0);
        $this->assertSame(BookingStatus::PENDING, $booking->fresh()->status);
    }

    private function createMockPayment(User $customer, string $bookingNumber): Payment
    {
        $response = $this->actingAs($customer)
            ->postJson("/api/v1/bookings/{$bookingNumber}/payments")
            ->assertCreated();

        return Payment::query()
            ->where('transaction_id', $response->json('data.attributes.transaction_id'))
            ->firstOrFail();
    }
}

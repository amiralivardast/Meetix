<?php

namespace Tests\Feature\Api\V1\Booking;

use App\Enums\BookingStatus;
use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreBookingTest extends BookingTestCase
{
    public function test_customer_without_verified_contact_cannot_create_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = User::factory()->unverified()->create([
            'role' => UserRole::CUSTOMER,
            'phone' => null,
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'CONTACT_NOT_VERIFIED');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_customer_with_verified_phone_and_unverified_email_can_create_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = User::factory()->unverified()->create([
            'role' => UserRole::CUSTOMER,
            'phone' => '09123456789',
            'phone_verified_at' => now(),
        ]);

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertCreated();

        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_customer_creates_pending_booking_with_price_snapshots_and_holds_capacity(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent();
        $first = $this->makeTicketType($event, ['price' => 2500, 'capacity' => 5]);
        $second = $this->makeTicketType($event, ['name' => 'Balcony', 'price' => 1500]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $payload = $this->validPayload($first, $second);
        $payload['status'] = 'confirmed';
        $payload['total_amount'] = 1;
        $payload['user_id'] = $this->makeUser(UserRole::ADMIN)->id;

        $response = $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $payload);

        $response->assertCreated()
            ->assertJsonPath('data.attributes.status', 'pending')
            ->assertJsonPath('data.attributes.total_amount', 8000)
            ->assertJsonPath('data.attributes.expires_at', now()->addMinutes(15)->toISOString())
            ->assertJsonMissingPath('data.id')
            ->assertJsonCount(2, 'data.relationships.items');

        $bookingNumber = $response->json('data.booking_number');
        $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{26}$/', $bookingNumber);

        $booking = Booking::query()->where('booking_number', $bookingNumber)->firstOrFail();
        $this->assertSame($customer->id, $booking->user_id);
        $this->assertSame($event->id, $booking->event_id);
        $this->assertSame('pending', $booking->status->value);
        $this->assertSame(8000, $booking->total_amount);
        $this->assertSame(2, $first->fresh()->reserved_quantity);
        $this->assertSame(2, $second->fresh()->reserved_quantity);
        $this->assertDatabaseHas('booking_items', [
            'booking_id' => $booking->id,
            'ticket_type_id' => $first->id,
            'quantity' => 2,
            'unit_price' => 2500,
            'subtotal' => 5000,
        ]);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('tickets', 0);
    }

    public function test_sales_can_start_at_the_current_time_and_exact_capacity_can_be_reserved(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, [
            'capacity' => 2,
            'sales_start_at' => now(),
            'sales_end_at' => now()->addHour(),
        ]);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", [
                'items' => [[
                    'ticket_type_ulid' => $ticketType->ulid,
                    'quantity' => 2,
                ]],
            ])
            ->assertCreated();

        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_a_second_booking_cannot_oversell_remaining_capacity(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['capacity' => 2]);
        $firstCustomer = $this->makeUser(UserRole::CUSTOMER);
        $secondCustomer = $this->makeUser(UserRole::CUSTOMER);

        $this->actingAs($firstCustomer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", [
                'items' => [[
                    'ticket_type_ulid' => $ticketType->ulid,
                    'quantity' => 2,
                ]],
            ])
            ->assertCreated();

        $this->actingAs($secondCustomer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", [
                'items' => [[
                    'ticket_type_ulid' => $ticketType->ulid,
                    'quantity' => 1,
                ]],
            ])
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'INSUFFICIENT_TICKET_INVENTORY');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_customer_cannot_create_a_second_pending_booking_for_the_same_event(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['capacity' => 10]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $payload = $this->validPayload($ticketType);

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $payload)
            ->assertCreated();

        $this->postJson("/api/v1/events/{$event->slug}/bookings", $payload)
            ->assertStatus(409)
            ->assertJsonPath('errors.0.code', 'PENDING_BOOKING_EXISTS');

        $this->assertDatabaseCount('bookings', 1);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
    }

    public function test_pending_booking_limit_is_per_customer_and_per_event(): void
    {
        $firstEvent = $this->makeEvent();
        $secondEvent = $this->makeEvent();
        $firstTicket = $this->makeTicketType($firstEvent);
        $secondTicket = $this->makeTicketType($secondEvent);
        $customer = $this->makeUser(UserRole::CUSTOMER);

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$firstEvent->slug}/bookings", $this->validPayload($firstTicket))
            ->assertCreated();

        $this->postJson("/api/v1/events/{$secondEvent->slug}/bookings", $this->validPayload($secondTicket))
            ->assertCreated();

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$firstEvent->slug}/bookings", $this->validPayload($firstTicket))
            ->assertCreated();

        $this->assertDatabaseCount('bookings', 3);
    }

    public static function inactiveBookingStatusesThatAllowAnotherBooking(): array
    {
        return [
            'cancelled' => [BookingStatus::CANCELLED],
            'expired' => [BookingStatus::EXPIRED],
        ];
    }

    #[DataProvider('inactiveBookingStatusesThatAllowAnotherBooking')]
    public function test_cancelled_or_expired_booking_does_not_block_a_new_booking(BookingStatus $status): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $this->makeBooking(
            $customer,
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 1]],
            status: $status,
            expiresAt: now()->subMinute()
        );

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertCreated();

        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_booking_that_reached_its_expiration_is_released_before_pending_limit_check(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['reserved_quantity' => 0]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $expiredBooking = $this->makeBooking(
            $customer,
            $event,
            [['ticket_type' => $ticketType, 'quantity' => 2]],
            expiresAt: now()->subSecond()
        );

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertCreated();

        $this->assertSame(BookingStatus::EXPIRED, $expiredBooking->fresh()->status);
        $this->assertSame(2, $ticketType->fresh()->reserved_quantity);
        $this->assertDatabaseCount('bookings', 2);
    }

    public function test_multiple_confirmed_bookings_do_not_block_a_new_pending_booking(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['capacity' => 20]);
        $customer = $this->makeUser(UserRole::CUSTOMER);

        foreach (range(1, 2) as $_) {
            $this->makeBooking(
                $customer,
                $event,
                [['ticket_type' => $ticketType, 'quantity' => 1]],
                status: BookingStatus::CONFIRMED
            );
        }

        $this->actingAs($customer)
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertCreated()
            ->assertJsonPath('data.attributes.status', 'pending');

        $this->assertDatabaseCount('bookings', 3);
        $this->assertSame(4, $ticketType->fresh()->reserved_quantity);
    }

    public function test_booking_creation_rate_limit_is_per_customer_and_includes_conflict_responses(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['capacity' => 100]);
        $customer = $this->makeUser(UserRole::CUSTOMER);
        $url = "/api/v1/events/{$event->slug}/bookings";
        $payload = $this->validPayload($ticketType);

        $this->actingAs($customer)
            ->postJson($url, $payload)
            ->assertCreated();

        for ($attempt = 0; $attempt < 9; $attempt++) {
            $this->postJson($url, $payload)->assertStatus(409);
        }

        $this->postJson($url, $payload)->assertStatus(429);
        $this->assertDatabaseCount('bookings', 1);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson($url, $payload)
            ->assertCreated();
    }

    public static function rolesThatCannotBook(): array
    {
        return [
            'organizer' => [UserRole::ORGANIZER],
            'administrator' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('rolesThatCannotBook')]
    public function test_non_customer_roles_receive_403(UserRole $role): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);

        $this->actingAs($this->makeUser($role))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertForbidden();

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_guest_receives_401(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);

        $this->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertUnauthorized();

        $this->assertDatabaseCount('bookings', 0);
    }

    public static function unavailableEventStatuses(): array
    {
        return [
            'pending' => [EventStatus::PENDING],
            'rejected' => [EventStatus::REJECTED],
            'cancelled' => [EventStatus::CANCELLED],
            'completed' => [EventStatus::COMPLETED],
        ];
    }

    #[DataProvider('unavailableEventStatuses')]
    public function test_non_published_event_statuses_cannot_be_booked(EventStatus $status): void
    {
        $event = $this->makeEvent(status: $status);
        $ticketType = $this->makeTicketType($event);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_BOOKABLE');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_started_event_cannot_be_booked(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent(attributes: [
            'start_at' => now()->subSecond(),
            'end_at' => now()->addHour(),
        ]);
        $ticketType = $this->makeTicketType($event);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_BOOKABLE');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_missing_event_returns_404(): void
    {
        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson('/api/v1/events/no-such-event/bookings', ['items' => []])
            ->assertNotFound();
    }

    public static function ticketTypesThatAreNotOnSale(): array
    {
        return [
            'inactive ticket type' => ['is_active', false],
            'sales have not started' => ['sales_start_at', 'future'],
            'sales have ended' => ['sales_end_at', 'past'],
        ];
    }

    #[DataProvider('ticketTypesThatAreNotOnSale')]
    public function test_inactive_or_out_of_window_ticket_type_cannot_be_booked(
        string $attribute,
        mixed $value
    ): void {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent();
        $overrides = match ($value) {
            'future' => [$attribute => now()->addSecond()],
            'past' => [$attribute => now()],
            default => [$attribute => $value],
        };
        $ticketType = $this->makeTicketType($event, $overrides);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'TICKET_TYPE_NOT_ON_SALE');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_sales_end_at_exactly_now_rejects_new_booking(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, [
            'sales_start_at' => now()->subHour(),
            'sales_end_at' => now(),
        ]);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($ticketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'TICKET_TYPE_NOT_ON_SALE');

        $this->assertDatabaseCount('bookings', 0);
    }

    public function test_ticket_type_from_another_event_cannot_be_booked_and_creates_no_partial_records(): void
    {
        $event = $this->makeEvent();
        $otherEvent = $this->makeEvent();
        $first = $this->makeTicketType($event);
        $foreignTicketType = $this->makeTicketType($otherEvent, ['name' => 'Foreign']);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($first, $foreignTicketType))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'TICKET_TYPES_UNAVAILABLE');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $first->fresh()->reserved_quantity);
        $this->assertSame(0, $foreignTicketType->fresh()->reserved_quantity);
    }

    public function test_unavailable_capacity_rolls_back_all_ticket_holds(): void
    {
        $event = $this->makeEvent();
        $available = $this->makeTicketType($event, ['name' => 'Available', 'capacity' => 10]);
        $soldOut = $this->makeTicketType($event, [
            'name' => 'Sold out',
            'capacity' => 2,
            'reserved_quantity' => 2,
        ]);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload($available, $soldOut))
            ->assertConflict()
            ->assertJsonPath('errors.0.code', 'INSUFFICIENT_TICKET_INVENTORY');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $available->fresh()->reserved_quantity);
        $this->assertSame(2, $soldOut->fresh()->reserved_quantity);
    }

    public static function invalidBookingPayloads(): array
    {
        return [
            'missing items' => [[], 'items'],
            'items is not an array' => [['items' => 'not-an-array'], 'items'],
            'empty items' => [['items' => []], 'items'],
            'item is not an array' => [['items' => ['not-an-object']], 'items.0'],
            'missing ticket type' => [['items' => [['quantity' => 1]]], 'items.0.ticket_type_ulid'],
            'unknown ticket type' => [['items' => [['ticket_type_ulid' => '01J00000000000000000000000', 'quantity' => 1]]], 'items.0.ticket_type_ulid', 'TICKET_TYPES_UNAVAILABLE'],
            'missing quantity' => [['items' => [['ticket_type_ulid' => '01J00000000000000000000000']]], 'items.0.quantity'],
            'zero quantity' => [['items' => [['ticket_type_ulid' => '01J00000000000000000000000', 'quantity' => 0]]], 'items.0.quantity'],
            'quantity above limit' => [['items' => [['ticket_type_ulid' => '01J00000000000000000000000', 'quantity' => 101]]], 'items.0.quantity'],
            'non integer quantity' => [['items' => [['ticket_type_ulid' => '01J00000000000000000000000', 'quantity' => 1.5]]], 'items.0.quantity'],
        ];
    }

    #[DataProvider('invalidBookingPayloads')]
    public function test_invalid_payload_returns_expected_error_without_creating_a_booking(
        array $payload,
        string $errorKey,
        ?string $errorCode = null
    ): void {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);

        $response = $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $payload);

        if ($errorCode === null) {
            $response->assertUnprocessable()->assertApiValidationErrors($errorKey);
        } else {
            $response->assertConflict()->assertJsonPath('errors.0.code', $errorCode);
        }

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_duplicate_ticket_types_are_rejected(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $payload = $this->validPayload($ticketType, $ticketType);

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('items.1.ticket_type_ulid');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }

    public function test_more_than_ten_ticket_types_are_rejected(): void
    {
        $event = $this->makeEvent();
        $ticketTypes = [];

        for ($index = 1; $index <= 11; $index++) {
            $ticketTypes[] = $this->makeTicketType($event, ['name' => "Ticket type {$index}"]);
        }

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $this->validPayload(...$ticketTypes))
            ->assertUnprocessable()
            ->assertApiValidationErrors('items');

        $this->assertDatabaseCount('bookings', 0);
        foreach ($ticketTypes as $ticketType) {
            $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
        }
    }

    public function test_client_cannot_submit_server_controlled_item_fields(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $payload = $this->validPayload($ticketType);
        $payload['items'][0]['unit_price'] = 1;
        $payload['items'][0]['subtotal'] = 1;

        $this->actingAs($this->makeUser(UserRole::CUSTOMER))
            ->postJson("/api/v1/events/{$event->slug}/bookings", $payload)
            ->assertUnprocessable()
            ->assertApiValidationErrors('items.0');

        $this->assertDatabaseCount('bookings', 0);
        $this->assertSame(0, $ticketType->fresh()->reserved_quantity);
    }
}

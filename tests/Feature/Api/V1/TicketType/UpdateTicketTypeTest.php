<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class UpdateTicketTypeTest extends TicketTypeTestCase
{
    public function test_admin_can_partially_update_a_ticket_type(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", [
            'price' => 1800,
            'description' => null,
        ])
            ->assertOk()
            ->assertJsonPath('data.attributes.price', 1800)
            ->assertJsonPath('data.attributes.description', null);

        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticketType->id,
            'price' => 1800,
            'description' => null,
        ]);
    }

    public function test_admin_cannot_update_ticket_types_for_cancelled_or_completed_events(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $ticketType = $this->makeTicketType($this->makeEvent(status: $status));
            $this->actingAs($admin);

            $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['price' => 2500])
                ->assertForbidden()
                ->assertJsonPath('errors.0.code', 'FORBIDDEN')
                ->assertJsonPath(
                    'errors.0.message',
                    'Ticket types cannot be changed for cancelled or completed events.'
                );

            $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id, 'price' => 1000]);
        }
    }

    public function test_guest_cannot_update_ticket_type(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['price' => 2000])->assertUnauthorized();
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_customer_and_organizer_cannot_update_ticket_type(UserRole $role): void
    {
        $user = $this->makeUser($role);
        $ticketType = $this->makeTicketType($this->makeEvent(owner: $user));
        $this->actingAs($user);

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['price' => 2000])
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'Only administrators can update ticket types.');

        $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id, 'price' => 1000]);
    }

    public function test_authorization_is_checked_before_update_validation(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", [])
            ->assertForbidden()
            ->assertJsonPath('errors.0.message', 'Only administrators can update ticket types.');
    }

    public static function invalidFields(): array
    {
        return [
            'empty name' => [['name' => ''], 'name', 'The name field is required.'],
            'name too short' => [['name' => 'A'], 'name', 'The name field must be at least 2 characters.'],
            'price negative' => [['price' => -1], 'price', 'The price field must be at least 0.'],
            'price decimal' => [['price' => 1.5], 'price', 'The price field must be an integer.'],
            'capacity zero' => [['capacity' => 0], 'capacity', 'The capacity field must be at least 1.'],
            'description too long' => [['description' => str_repeat('x', 2001)], 'description', 'The description field must not be greater than 2000 characters.'],
            'invalid active flag' => [['is_active' => 'yes'], 'is_active', 'The is active field must be true or false.'],
            'sales end before start' => [['sales_start_at' => '2030-01-03T00:00:00Z', 'sales_end_at' => '2030-01-02T00:00:00Z'], 'sales_end_at', 'Sales end date must be after sales start date.'],
        ];
    }

    #[DataProvider('invalidFields')]
    public function test_invalid_update_values_return_validation_errors(array $override, string $field, string $message): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", $override)
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);
    }

    public static function invalidSalesDates(): array
    {
        return [
            'invalid start date' => [
                ['sales_start_at' => 'not-a-date'],
                'sales_start_at',
                'The sales start at field must be a valid date.',
            ],
            'invalid end date' => [
                ['sales_end_at' => 'not-a-date'],
                'sales_end_at',
                'The sales end at field must be a valid date.',
            ],
            'both dates invalid' => [
                ['sales_start_at' => 'not-a-date', 'sales_end_at' => 'also-not-a-date'],
                'sales_start_at',
                'The sales start at field must be a valid date.',
            ],
        ];
    }

    #[DataProvider('invalidSalesDates')]
    public function test_invalid_sales_dates_are_reported_as_validation_errors_without_server_exception(
        array $payload,
        string $field,
        string $message
    ): void {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", $payload)
            ->assertUnprocessable()
            ->assertJsonPath("errors.0.details.fields.{$field}.0", $message);
    }

    public function test_update_rejects_sales_datetime_without_timezone_offset(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent());
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", [
            'sales_end_at' => '2030-01-03T18:00:00',
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.0.details.fields.sales_end_at.0',
                'The sales end at must be an ISO 8601 date-time with a timezone offset.'
            );

        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticketType->id,
            'sales_end_at' => $ticketType->sales_end_at->format('Y-m-d H:i:s'),
        ]);
    }

    public function test_ticket_type_name_must_be_unique_within_its_event_but_can_remain_unchanged(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, ['name' => 'General']);
        $this->makeTicketType($event, ['name' => 'Premium']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['name' => 'Premium'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.details.fields.name.0', 'The name has already been taken.');

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['name' => 'General'])
            ->assertOk()
            ->assertJsonPath('data.attributes.name', 'General');
    }

    public function test_capacity_cannot_be_lowered_below_reserved_quantity(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent(), [
            'capacity' => 10,
            'reserved_quantity' => 5,
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['capacity' => 4])
            ->assertUnprocessable()
            ->assertJsonPath('errors.0.code', 'TICKET_CAPACITY_BELOW_RESERVED')
            ->assertJsonPath('errors.0.details.fields.capacity.0', 'Capacity cannot be lower than the number of reserved tickets.');

        $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id, 'capacity' => 10]);
    }

    public function test_capacity_can_equal_reserved_quantity_and_exposes_sold_out_state(): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent(), [
            'capacity' => 10,
            'reserved_quantity' => 5,
        ]);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", ['capacity' => 5])
            ->assertOk()
            ->assertJsonPath('data.attributes.available_quantity', 0)
            ->assertJsonPath('data.attributes.is_sold_out', true);
    }

    public function test_event_id_in_payload_is_ignored(): void
    {
        $event = $this->makeEvent();
        $otherEvent = $this->makeEvent();
        $ticketType = $this->makeTicketType($event);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson("/api/v1/ticket-types/{$ticketType->ulid}", [
            'event_id' => $otherEvent->id,
            'price' => 2200,
        ])->assertOk()->assertJsonPath('data.relationships.event.id', $event->id);
    }

    public function test_missing_ticket_type_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->patchJson('/api/v1/ticket-types/01arz3ndektsv4rrffq69g5fav', ['price' => 2000])->assertNotFound();
    }
}

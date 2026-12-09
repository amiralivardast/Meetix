<?php

namespace Tests\Feature\Api\V1\TicketType;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class StoreTicketTypeTest extends TicketTypeTestCase
{
    public function test_admin_can_create_ticket_type_for_an_event(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $this->validPayload())
            ->assertCreated()
            ->assertJsonPath('data.attributes.name', 'Premium')
            ->assertJsonPath('data.attributes.price', 2500)
            ->assertJsonPath('data.attributes.capacity', 30)
            ->assertJsonPath('data.attributes.is_active', true)
            ->assertJsonPath('data.relationships.event.id', $event->id);

        $this->assertDatabaseHas('ticket_types', [
            'id' => $response->json('data.id'),
            'event_id' => $event->id,
            'name' => 'Premium',
            'price' => 2500,
            'capacity' => 30,
            'reserved_quantity' => 0,
        ]);
    }

    public function test_admin_cannot_create_ticket_types_for_cancelled_or_completed_events(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $event = $this->makeEvent(status: $status);
            $this->actingAs($admin);

            $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $this->validPayload())
                ->assertForbidden()
                ->assertJsonPath(
                    'message',
                    'Ticket types cannot be changed for cancelled or completed events.'
                );
        }

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_guest_cannot_create_ticket_type(): void
    {
        $event = $this->makeEvent();

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $this->validPayload())
            ->assertUnauthorized();

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public static function nonAdminRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('nonAdminRoles')]
    public function test_customer_and_organizer_cannot_create_ticket_type(UserRole $role): void
    {
        $user = $this->makeUser($role);
        $event = $this->makeEvent(owner: $user);
        $this->actingAs($user);

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $this->validPayload())
            ->assertForbidden()
            ->assertJsonPath('message', 'Only administrators can create ticket types.');

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_authorization_is_checked_before_payload_validation(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ORGANIZER));

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", [])
            ->assertForbidden()
            ->assertJsonPath('message', 'Only administrators can create ticket types.');
    }

    public function test_creation_rejects_sales_datetime_without_timezone_offset(): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $payload = $this->validPayload();
        $payload['sales_start_at'] = '2030-01-03T18:00:00';

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.sales_start_at.0',
                'The sales start at must be an ISO 8601 date-time with a timezone offset.'
            );

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public static function invalidRequiredFields(): array
    {
        return [
            'missing name' => [['name' => null], 'name', 'The name field is required.'],
            'name too short' => [['name' => 'A'], 'name', 'The name field must be at least 2 characters.'],
            'name too long' => [['name' => str_repeat('a', 256)], 'name', 'The name field must not be greater than 255 characters.'],
            'missing price' => [['price' => null], 'price', 'The price field is required.'],
            'negative price' => [['price' => -1], 'price', 'The price field must be at least 0.'],
            'fractional price' => [['price' => 1.5], 'price', 'The price field must be an integer.'],
            'missing capacity' => [['capacity' => null], 'capacity', 'The capacity field is required.'],
            'zero capacity' => [['capacity' => 0], 'capacity', 'The capacity field must be at least 1.'],
            'missing sales start' => [['sales_start_at' => null], 'sales_start_at', 'The sales start at field is required.'],
            'invalid sales start' => [['sales_start_at' => 'not-a-date'], 'sales_start_at', 'The sales start at field must be a valid date.'],
            'missing sales end' => [['sales_end_at' => null], 'sales_end_at', 'The sales end at field is required.'],
            'invalid sales end' => [['sales_end_at' => 'not-a-date'], 'sales_end_at', 'The sales end at field must be a valid date.'],
        ];
    }

    #[DataProvider('invalidRequiredFields')]
    public function test_invalid_required_fields_return_validation_errors(array $override, string $field, string $message): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", array_replace($this->validPayload(), $override))
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$field}.0", $message);

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public static function invalidOptionalFields(): array
    {
        return [
            'description type' => [['description' => 123], 'description', 'The description field must be a string.'],
            'description length' => [['description' => str_repeat('x', 2001)], 'description', 'The description field must not be greater than 2000 characters.'],
            'active flag' => [['is_active' => 'yes'], 'is_active', 'The is active field must be true or false.'],
            'sales end before start' => [['sales_start_at' => '2030-01-02T00:00:00Z', 'sales_end_at' => '2030-01-01T00:00:00Z'], 'sales_end_at', 'The sales end at field must be a date after sales start at.'],
        ];
    }

    #[DataProvider('invalidOptionalFields')]
    public function test_invalid_optional_or_cross_field_values_are_rejected(array $override, string $field, string $message): void
    {
        $event = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", array_replace($this->validPayload(), $override))
            ->assertUnprocessable()
            ->assertJsonPath("errors.{$field}.0", $message);

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_ticket_type_name_must_be_unique_within_the_same_event(): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event, ['name' => 'Premium']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", $this->validPayload())
            ->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'The name has already been taken.');

        $this->assertDatabaseCount('ticket_types', 1);
    }

    public function test_same_ticket_type_name_is_allowed_for_different_events(): void
    {
        $event = $this->makeEvent();
        $otherEvent = $this->makeEvent();
        $this->makeTicketType($event, ['name' => 'Premium']);
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$otherEvent->slug}/ticket-types", $this->validPayload())->assertCreated();

        $this->assertDatabaseCount('ticket_types', 2);
    }

    public function test_event_id_in_payload_cannot_reassign_created_ticket_type(): void
    {
        $event = $this->makeEvent();
        $otherEvent = $this->makeEvent();
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson("/api/v1/events/{$event->slug}/ticket-types", [
            ...$this->validPayload(),
            'event_id' => $otherEvent->id,
        ])->assertCreated()->assertJsonPath('data.relationships.event.id', $event->id);
    }

    public function test_missing_event_returns_not_found(): void
    {
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->postJson('/api/v1/events/missing-event/ticket-types', $this->validPayload())->assertNotFound();
    }

    private function validPayload(): array
    {
        return [
            'name' => 'Premium',
            'description' => 'Premium access.',
            'price' => 2500,
            'capacity' => 30,
            'sales_start_at' => now()->subHour()->toISOString(),
            'sales_end_at' => now()->addDays(9)->toISOString(),
            'is_active' => true,
        ];
    }
}

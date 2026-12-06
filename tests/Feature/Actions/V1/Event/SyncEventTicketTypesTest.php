<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\SyncEventTicketTypes;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Api\V1\Event\EventTestCase;

class SyncEventTicketTypesTest extends EventTestCase
{
    public function test_it_updates_and_creates_submitted_types_and_deactivates_omitted_types(): void
    {
        $event = $this->makeEvent();
        $existing = $this->makeTicketType($event, [
            'reserved_quantity' => 3,
        ]);
        $omitted = $this->makeTicketType($event, ['name' => 'Omitted']);
        $action = $this->app->make(SyncEventTicketTypes::class);
        $submitted = [
            $this->validTicketTypePayload([
                'id' => $existing->id,
                'name' => $existing->name,
                'price' => 2500,
                'capacity' => 5,
            ]),
            $this->validTicketTypePayload(['name' => 'New Type']),
        ];

        $action->execute($event, $submitted);

        $this->assertDatabaseHas('ticket_types', [
            'id' => $existing->id,
            'price' => 2500,
            'capacity' => 5,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'event_id' => $event->id,
            'name' => 'New Type',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('ticket_types', [
            'id' => $omitted->id,
            'is_active' => false,
        ]);
    }

    public function test_it_rejects_a_ticket_type_that_belongs_to_another_event(): void
    {
        $event = $this->makeEvent();
        $foreignType = $this->makeTicketType($this->makeEvent());
        $action = $this->app->make(SyncEventTicketTypes::class);
        $submitted = [$this->validTicketTypePayload(['id' => $foreignType->id])];

        try {
            $action->execute($event, $submitted);
            $this->fail('A foreign event ticket type was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'A ticket type does not belong to this event.',
                $exception->errors()['ticket_types'][0]
            );
        }

        $this->assertSame(1000, $foreignType->fresh()->price);
    }

    public function test_it_rejects_capacity_below_the_reserved_quantity(): void
    {
        $event = $this->makeEvent();
        $ticketType = $this->makeTicketType($event, [
            'capacity' => 10,
            'reserved_quantity' => 4,
        ]);
        $action = $this->app->make(SyncEventTicketTypes::class);

        try {
            $action->execute($event, [
                $this->validTicketTypePayload([
                    'id' => $ticketType->id,
                    'capacity' => 3,
                ]),
            ]);
            $this->fail('Capacity below the reserved quantity was accepted.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Capacity cannot be lower than reserved quantity.',
                $exception->errors()['ticket_types'][0]
            );
        }

        $this->assertSame(10, $ticketType->fresh()->capacity);
    }
}

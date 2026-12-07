<?php

namespace Tests\Feature\Actions\V1\TicketType;

use App\Actions\V1\TicketType\CreateTicketType;
use App\Actions\V1\TicketType\DeleteTicketType;
use App\Actions\V1\TicketType\EnsureEventAllowsTicketTypeChanges;
use App\Actions\V1\TicketType\UpdateTicketType;
use App\Enums\EventStatus;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\V1\TicketType\TicketTypeTestCase;

class EnsureEventAllowsTicketTypeChangesTest extends TicketTypeTestCase
{
    public static function statusesThatAllowTicketTypeChanges(): array
    {
        return [
            'pending event' => [EventStatus::PENDING],
            'published event' => [EventStatus::PUBLISHED],
            'rejected event' => [EventStatus::REJECTED],
        ];
    }

    #[DataProvider('statusesThatAllowTicketTypeChanges')]
    public function test_it_allows_changes_for_events_that_are_not_final(EventStatus $status): void
    {
        $event = $this->makeEvent(status: $status);

        $this->app->make(EnsureEventAllowsTicketTypeChanges::class)->execute($event);

        $this->assertSame($status, $event->fresh()->status);
    }

    #[DataProvider('statusesThatAllowTicketTypeChanges')]
    public function test_ticket_type_creation_succeeds_for_non_final_events(EventStatus $status): void
    {
        $event = $this->makeEvent(status: $status);

        $ticketType = $this->app->make(CreateTicketType::class)->execute(
            $event,
            $this->validPayload()
        );

        $this->assertModelExists($ticketType);
        $this->assertSame($event->id, $ticketType->event_id);
        $this->assertDatabaseCount('ticket_types', 1);
    }

    #[DataProvider('statusesThatAllowTicketTypeChanges')]
    public function test_ticket_type_updates_succeed_for_non_final_events(EventStatus $status): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent(status: $status));

        $updated = $this->app->make(UpdateTicketType::class)->execute(
            $ticketType,
            ['price' => 2500]
        );

        $this->assertSame(2500, $updated->price);
        $this->assertDatabaseHas('ticket_types', [
            'id' => $ticketType->id,
            'price' => 2500,
        ]);
    }

    #[DataProvider('statusesThatAllowTicketTypeChanges')]
    public function test_ticket_type_deletions_succeed_for_non_final_events(EventStatus $status): void
    {
        $ticketType = $this->makeTicketType($this->makeEvent(status: $status));

        $this->app->make(DeleteTicketType::class)->execute($ticketType);

        $this->assertDatabaseMissing('ticket_types', ['id' => $ticketType->id]);
    }

    public static function finalEventStatuses(): array
    {
        return [
            'cancelled event' => [EventStatus::CANCELLED],
            'completed event' => [EventStatus::COMPLETED],
        ];
    }

    #[DataProvider('finalEventStatuses')]
    public function test_it_rejects_changes_for_cancelled_or_completed_events(EventStatus $status): void
    {
        $event = $this->makeEvent(status: $status);

        try {
            $this->app->make(EnsureEventAllowsTicketTypeChanges::class)->execute($event);
            $this->fail('Ticket type changes were allowed for a final event.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'Ticket types cannot be changed for cancelled or completed events.',
                $exception->errors()['event'][0]
            );
        }

        $this->assertSame($status, $event->fresh()->status);
    }

    public function test_it_rejects_ticket_type_creation_for_final_events(): void
    {
        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $event = $this->makeEvent(status: $status);

            try {
                $this->app->make(CreateTicketType::class)->execute($event, $this->validPayload());
                $this->fail('A ticket type was created for a final event.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'Ticket types cannot be changed for cancelled or completed events.',
                    $exception->errors()['event'][0]
                );
            }
        }

        $this->assertDatabaseCount('ticket_types', 0);
    }

    public function test_it_rejects_ticket_type_updates_for_final_events(): void
    {
        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $ticketType = $this->makeTicketType($this->makeEvent(status: $status));

            try {
                $this->app->make(UpdateTicketType::class)->execute($ticketType, ['price' => 2500]);
                $this->fail('A ticket type on a final event was updated.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'Ticket types cannot be changed for cancelled or completed events.',
                    $exception->errors()['event'][0]
                );
            }

            $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id, 'price' => 1000]);
        }
    }

    public function test_it_rejects_ticket_type_deletion_for_final_events(): void
    {
        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $ticketType = $this->makeTicketType($this->makeEvent(status: $status));

            try {
                $this->app->make(DeleteTicketType::class)->execute($ticketType);
                $this->fail('A ticket type on a final event was deleted.');
            } catch (ValidationException $exception) {
                $this->assertSame(
                    'Ticket types cannot be changed for cancelled or completed events.',
                    $exception->errors()['event'][0]
                );
            }

            $this->assertDatabaseHas('ticket_types', ['id' => $ticketType->id]);
        }
    }

    private function validPayload(): array
    {
        return [
            'name' => 'Premium',
            'price' => 2500,
            'capacity' => 30,
            'sales_start_at' => now()->toDateTimeString(),
            'sales_end_at' => now()->addDays(9)->toDateTimeString(),
        ];
    }
}

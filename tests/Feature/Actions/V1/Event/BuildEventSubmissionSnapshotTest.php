<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\BuildEventSubmissionSnapshot;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Api\V1\Event\EventTestCase;

class BuildEventSubmissionSnapshotTest extends EventTestCase
{
    public function test_it_builds_a_snapshot_from_the_event_and_normalizes_submitted_ticket_types(): void
    {
        $event = $this->makeEvent();
        $existingTicket = $this->makeTicketType($event);
        $newTicket = $this->validTicketTypePayload(['name' => 'Balcony']);
        $newTicket['id'] = $existingTicket->id;

        $snapshot = $this->app->make(BuildEventSubmissionSnapshot::class)->execute(
            $event,
            ['title' => 'Proposed event title'],
            [$newTicket]
        );

        $this->assertSame('Proposed event title', $snapshot['title']);
        $this->assertSame($existingTicket->id, $snapshot['ticket_types'][0]['id']);
        $this->assertSame('Balcony', $snapshot['ticket_types'][0]['name']);
        $this->assertSame(true, $snapshot['ticket_types'][0]['is_active']);
    }

    public function test_it_rejects_ticket_types_that_belong_to_another_event(): void
    {
        $event = $this->makeEvent();
        $otherEvent = $this->makeEvent();
        $foreignTicket = $this->makeTicketType($otherEvent);
        $payload = $this->validTicketTypePayload(['id' => $foreignTicket->id]);

        try {
            $this->app->make(BuildEventSubmissionSnapshot::class)->execute(
                $event,
                [],
                [$payload]
            );
            $this->fail('A foreign event ticket type should be rejected.');
        } catch (ValidationException $exception) {
            $this->assertSame(
                'One or more ticket types do not belong to this event.',
                $exception->errors()['ticket_types'][0]
            );
        }
    }

    public function test_it_merges_partial_changes_into_the_previous_snapshot_when_ticket_types_are_omitted(): void
    {
        $event = $this->makeEvent();
        $previousSnapshot = [
            'title' => 'Previously proposed title',
            'slug' => 'previously-proposed-title',
            'description' => 'Previously proposed description.',
            'ticket_types' => [[
                'id' => null,
                'name' => 'Proposed ticket',
                'description' => null,
                'price' => 1500,
                'capacity' => 25,
                'sales_start_at' => '2026-12-10T09:00:00.000000Z',
                'sales_end_at' => '2026-12-20T09:00:00.000000Z',
                'is_active' => true,
            ]],
        ];

        $snapshot = $this->app->make(BuildEventSubmissionSnapshot::class)->execute(
            $event,
            ['location' => 'Updated Hall'],
            null,
            $previousSnapshot
        );

        $this->assertSame('Previously proposed title', $snapshot['title']);
        $this->assertSame('Previously proposed description.', $snapshot['description']);
        $this->assertSame('Updated Hall', $snapshot['location']);
        $this->assertSame($previousSnapshot['ticket_types'], $snapshot['ticket_types']);
    }
}

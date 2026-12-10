<?php

namespace Tests\Feature\Actions\V1\Event;

use App\Actions\V1\Event\BuildEventSubmissionSnapshot;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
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
        $this->assertSame('proposed-event-title', $snapshot['slug']);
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
        } catch (ApiErrorException $exception) {
            $this->assertSame(ApiErrorCode::TICKET_TYPES_UNAVAILABLE, $exception->errorCode);
            $this->assertSame(409, $exception->errorCode->httpStatus());
            $this->assertSame(['fields' => [
                'ticket_types' => ['One or more ticket types are unavailable for this event.'],
            ]], $exception->details);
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

    public function test_it_preserves_the_existing_slug_when_the_title_does_not_change(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);

        $snapshot = $this->app->make(BuildEventSubmissionSnapshot::class)->execute(
            $event,
            ['title' => $event->title, 'location' => 'New location'],
            null
        );

        $this->assertSame($event->slug, $snapshot['slug']);
        $this->assertSame('New location', $snapshot['location']);
        $this->assertSame($ticket->id, $snapshot['ticket_types'][0]['id']);
    }

    public function test_it_adds_a_suffix_when_a_changed_title_slug_is_already_taken(): void
    {
        $event = $this->makeEvent();
        $this->makeEvent(attributes: [
            'title' => 'Proposed event title',
            'slug' => 'proposed-event-title',
        ]);

        $snapshot = $this->app->make(BuildEventSubmissionSnapshot::class)->execute(
            $event,
            ['title' => 'Proposed event title'],
            null
        );

        $this->assertSame('proposed-event-title-1', $snapshot['slug']);
    }
}

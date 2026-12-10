<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;

class AdminIndexEventsTest extends EventTestCase
{
    public function test_admin_can_list_events_including_non_public_statuses(): void
    {
        $events = [];
        foreach (EventStatus::cases() as $status) {
            $events[] = $this->makeEvent(status: $status);
        }
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->getJson('/api/v1/admin/events')->assertOk();

        $this->assertSame(
            collect($events)->pluck('id')->sort()->values()->all(),
            collect($response->json('data'))->pluck('id')->sort()->values()->all()
        );
        $this->assertSame(count(EventStatus::cases()), $response->json('meta.total'));
    }

    public function test_guest_customer_and_organizer_cannot_list_admin_events(): void
    {
        $this->getJson('/api/v1/admin/events')->assertUnauthorized();

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $this->actingAs($this->makeUser($role));
            $this->getJson('/api/v1/admin/events')
                ->assertForbidden()
                ->assertJsonPath('errors.0.message', 'This action is unauthorized.');
        }
    }

    public function test_admin_event_listing_supports_filters_and_pagination(): void
    {
        $admin = $this->makeUser(UserRole::ADMIN);
        $matching = $this->makeEvent(attributes: ['title' => 'Review Target']);
        $other = $this->makeEvent(attributes: ['title' => 'Another Event']);
        foreach (range(1, 15) as $number) {
            $this->makeEvent(attributes: ['title' => "Extra Event {$number}"]);
        }
        $this->actingAs($admin);

        $this->getJson('/api/v1/admin/events?search=Review')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matching->id);

        $this->getJson('/api/v1/admin/events?status=published')
            ->assertOk()
            ->assertJsonPath('meta.total', 17)
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.last_page', 2);

        $this->assertModelExists($other);
    }

    public function test_event_row_shows_current_values_and_pending_proposal_separately(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $originalTitle = $event->title;
        $ticket = $this->makeTicketType($event);
        $snapshot = $this->snapshot($event, [
            'title' => 'Proposed event title',
            'ticket_types' => [$this->validTicketTypePayload([
                'id' => $ticket->id,
                'name' => 'General',
                'price' => 2400,
            ])],
        ]);
        $submission = $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            snapshot: $snapshot
        );
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $response = $this->getJson('/api/v1/admin/events')->assertOk();
        $row = collect($response->json('data'))->firstWhere('id', $event->id);

        $this->assertSame($originalTitle, $row['attributes']['title']);
        $this->assertSame(1000, $row['relationships']['ticket_types'][0]['attributes']['price']);
        $this->assertSame($submission->id, $row['relationships']['pending_submission']['id']);
        $this->assertSame('pending', $row['relationships']['pending_submission']['attributes']['status']);
        $this->assertSame('Proposed event title', $row['relationships']['pending_submission']['attributes']['snapshot']['title']);
        $this->assertSame(2400, $row['relationships']['pending_submission']['attributes']['snapshot']['ticket_types'][0]['price']);
        $this->assertSame($owner->id, $row['relationships']['pending_submission']['attributes']['submitted_by']);
    }

    public function test_admin_listing_returns_null_pending_submission_when_none_is_pending(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $this->makeSubmission(
            $event,
            $owner,
            EventSubmissionType::UPDATE,
            EventSubmissionStatus::CANCELLED
        );
        $this->actingAs($this->makeUser(UserRole::ADMIN));

        $this->getJson('/api/v1/admin/events')
            ->assertOk()
            ->assertJsonPath('data.0.relationships.pending_submission', null);
    }
}

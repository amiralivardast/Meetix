<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;

class ShowEventTest extends EventTestCase
{
    public function test_guest_can_view_published_event_and_active_ticket_types(): void
    {
        $event = $this->makeEvent();
        $ticket = $this->makeTicketType($event);
        $this->makeTicketType($event, ['name' => 'Hidden', 'is_active' => false]);

        $this->getJson("/api/v1/events/{$event->slug}")
            ->assertOk()
            ->assertJsonPath('data.id', $event->id)
            ->assertJsonPath('data.attributes.status', 'published')
            ->assertJsonPath('data.relationships.ticket_types.0.id', $ticket->id)
            ->assertJsonCount(1, 'data.relationships.ticket_types');
    }

    public function test_ended_published_event_is_hidden_from_public_but_remains_visible_to_managers(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(
            owner: $owner,
            attributes: [
                'start_at' => now()->subHours(2),
                'end_at' => now(),
            ]
        );
        $this->makeTicketType($event);

        $this->getJson("/api/v1/events/{$event->slug}")
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_FOUND')
            ->assertJsonPath('errors.0.message', 'Event not found.');

        $customer = $this->makeUser(UserRole::CUSTOMER);
        $this->actingAs($customer)
            ->getJson("/api/v1/events/{$event->slug}")
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_FOUND')
            ->assertJsonPath('errors.0.message', 'Event not found.');

        foreach ([$owner, $this->makeUser(UserRole::ADMIN)] as $manager) {
            $this->actingAs($manager)
                ->getJson("/api/v1/events/{$event->slug}")
                ->assertOk()
                ->assertJsonPath('data.id', $event->id);
        }

        $this->assertSame(EventStatus::PUBLISHED, $event->fresh()->status);
    }

    public function test_event_id_is_not_accepted_as_a_route_identifier(): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event);

        $this->getJson("/api/v1/events/{$event->id}")->assertNotFound();
    }

    public static function publicRoles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('publicRoles')]
    public function test_all_authenticated_roles_can_view_published_events(UserRole $role): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $this->actingAs($this->makeUser($role));

        $this->getJson("/api/v1/events/{$event->slug}")->assertOk()->assertJsonPath('data.id', $event->id);
    }

    public function test_event_without_active_ticket_types_is_hidden_from_public_but_visible_to_managers(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner);
        $this->makeTicketType($event, ['is_active' => false]);

        $this->getJson("/api/v1/events/{$event->slug}")
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_FOUND')
            ->assertJsonPath('errors.0.message', 'Event not found.');

        foreach ([$owner, $this->makeUser(UserRole::ADMIN)] as $manager) {
            $this->actingAs($manager);
            $this->getJson("/api/v1/events/{$event->slug}")
                ->assertOk()
                ->assertJsonCount(1, 'data.relationships.ticket_types');
        }
    }

    public function test_non_public_event_is_hidden_from_non_managers_with_the_same_404_as_missing_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $this->makeTicketType($event);

        $existingResponse = $this->getJson("/api/v1/events/{$event->slug}")
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_FOUND')
            ->assertJsonPath('errors.0.message', 'Event not found.');
        $missingResponse = $this->getJson('/api/v1/events/missing-event')
            ->assertNotFound()
            ->assertJsonPath('errors.0.code', 'EVENT_NOT_FOUND')
            ->assertJsonPath('errors.0.message', 'Event not found.');

        $this->assertSame($existingResponse->json('errors.0'), $missingResponse->json('errors.0'));
    }

    public function test_owner_can_view_pending_event_and_admin_can_view_rejected_event(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $pending = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $this->actingAs($owner);
        $this->getJson("/api/v1/events/{$pending->slug}")->assertOk();

        $rejected = $this->makeEvent(status: EventStatus::REJECTED);
        $this->actingAs($this->makeUser(UserRole::ADMIN));
        $this->getJson("/api/v1/events/{$rejected->slug}")->assertOk();
    }

    public function test_owner_does_not_get_proposed_ticket_types_from_submission_as_live_event_data(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $submission = $this->makeSubmission($event, $owner, snapshot: [
            ...$this->snapshot($event),
            'ticket_types' => [$this->validTicketTypePayload()],
        ]);
        $this->actingAs($owner);

        $this->getJson("/api/v1/events/{$event->slug}")
            ->assertOk()
            ->assertJsonCount(0, 'data.relationships.ticket_types');

        $this->assertCount(1, $submission->snapshot['ticket_types']);
    }

    public static function publicCannotSeeStatuses(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'unrelated organizer' => [UserRole::ORGANIZER],
        ];
    }

    #[DataProvider('publicCannotSeeStatuses')]
    public function test_non_managers_cannot_view_rejected_or_cancelled_events(UserRole $role): void
    {
        $user = $this->makeUser($role);
        foreach ([EventStatus::REJECTED, EventStatus::CANCELLED] as $status) {
            $event = $this->makeEvent(status: $status);
            $this->actingAs($user);

            $this->getJson("/api/v1/events/{$event->slug}")->assertNotFound();
        }
    }
}

<?php

namespace Tests\Feature\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use PHPUnit\Framework\Attributes\DataProvider;

class IndexEventsTest extends EventTestCase
{
    public function test_guest_can_only_list_published_events_with_active_ticket_types(): void
    {
        $visible = $this->makeEvent();
        $this->makeTicketType($visible);
        $inactiveOnly = $this->makeEvent();
        $this->makeTicketType($inactiveOnly, ['is_active' => false]);
        $pending = $this->makeEvent(status: EventStatus::PENDING);
        $this->makeTicketType($pending);

        $response = $this->getJson('/api/v1/events')->assertOk();

        $this->assertSame([$visible->id], collect($response->json('data'))->pluck('id')->all());
        $this->assertSame(1, $response->json('meta.total'));
    }

    public static function roles(): array
    {
        return [
            'customer' => [UserRole::CUSTOMER],
            'organizer' => [UserRole::ORGANIZER],
            'admin' => [UserRole::ADMIN],
        ];
    }

    #[DataProvider('roles')]
    public function test_authenticated_roles_receive_the_same_public_event_listing(UserRole $role): void
    {
        $event = $this->makeEvent();
        $this->makeTicketType($event);
        $this->actingAs($this->makeUser($role));

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $event->id);
    }

    public function test_event_filters_apply_without_exposing_unpublished_events(): void
    {
        $matches = $this->makeEvent(attributes: ['title' => 'Jazz by the River', 'location' => 'River Hall']);
        $this->makeTicketType($matches);
        $unmatched = $this->makeEvent(attributes: ['title' => 'Rock Night']);
        $this->makeTicketType($unmatched);
        $pending = $this->makeEvent(status: EventStatus::PENDING, attributes: ['title' => 'Jazz Pending']);
        $this->makeTicketType($pending);

        $this->getJson('/api/v1/events?search=Jazz&location=River&status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/events?search=Jazz&location=River')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $matches->id);
    }

    public function test_listing_paginates_at_fifteen_events(): void
    {
        foreach (range(1, 16) as $number) {
            $event = $this->makeEvent(attributes: ['title' => "Public Event {$number}"]);
            $this->makeTicketType($event);
        }

        $this->getJson('/api/v1/events')
            ->assertOk()
            ->assertJsonCount(15, 'data')
            ->assertJsonPath('meta.total', 16)
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.last_page', 2);
    }
}

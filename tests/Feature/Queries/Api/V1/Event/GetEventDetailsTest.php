<?php

namespace Tests\Feature\Queries\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Queries\Api\V1\Event\GetEventDetails;
use Illuminate\Support\Carbon;
use Tests\Feature\Api\V1\Event\EventTestCase;

class GetEventDetailsTest extends EventTestCase
{
    public function test_public_event_details_include_only_active_ticket_types(): void
    {
        $event = $this->makeEvent();
        $active = $this->makeTicketType($event, ['name' => 'Active']);
        $this->makeTicketType($event, ['name' => 'Inactive', 'is_active' => false]);
        $query = $this->app->make(GetEventDetails::class);

        $result = $query->execute($event->slug, null);

        $this->assertInstanceOf(Event::class, $result);
        $this->assertSame([$active->id], $result->ticketTypes->pluck('id')->all());
        $this->assertTrue($result->relationLoaded('category'));
        $this->assertTrue($result->relationLoaded('organizer'));
    }

    public function test_owner_and_admin_can_read_unpublished_event_with_all_ticket_types(): void
    {
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(owner: $owner, status: EventStatus::PENDING);
        $active = $this->makeTicketType($event, ['name' => 'Active']);
        $inactive = $this->makeTicketType($event, ['name' => 'Inactive', 'is_active' => false]);
        $query = $this->app->make(GetEventDetails::class);

        $ownerResult = $query->execute($event->slug, $owner);
        $adminResult = $query->execute(
            $event->slug,
            $this->makeUser(UserRole::ADMIN)
        );

        $this->assertInstanceOf(Event::class, $ownerResult);
        $this->assertInstanceOf(Event::class, $adminResult);

        $expectedIds = [$active->id, $inactive->id];
        $ownerIds = $ownerResult->ticketTypes->pluck('id')->all();
        $adminIds = $adminResult->ticketTypes->pluck('id')->all();
        sort($expectedIds);
        sort($ownerIds);
        sort($adminIds);

        $this->assertSame($expectedIds, $ownerIds);
        $this->assertSame($expectedIds, $adminIds);
    }

    public function test_it_hides_missing_unpublished_and_public_events_without_active_types(): void
    {
        $unpublished = $this->makeEvent(status: EventStatus::PENDING);
        $noActiveTypes = $this->makeEvent();
        $this->makeTicketType($noActiveTypes, ['is_active' => false]);
        $query = $this->app->make(GetEventDetails::class);

        $this->assertNull($query->execute('missing-event', null));
        $this->assertNull($query->execute($unpublished->slug, null));
        $this->assertNull($query->execute($noActiveTypes->slug, null));
    }

    public function test_it_hides_ended_published_events_from_public_users_but_keeps_manager_access(): void
    {
        $this->travelTo(Carbon::parse('2026-12-08 10:00:00'));
        $owner = $this->makeUser(UserRole::ORGANIZER);
        $event = $this->makeEvent(
            owner: $owner,
            status: EventStatus::PUBLISHED,
            attributes: [
                'start_at' => now()->subHours(2),
                'end_at' => now(),
            ]
        );
        $this->makeTicketType($event);
        $query = $this->app->make(GetEventDetails::class);

        $this->assertNull($query->execute($event->slug, null));
        $this->assertNull(
            $query->execute($event->slug, $this->makeUser(UserRole::CUSTOMER))
        );
        $this->assertInstanceOf(Event::class, $query->execute($event->slug, $owner));
        $this->assertInstanceOf(
            Event::class,
            $query->execute($event->slug, $this->makeUser(UserRole::ADMIN))
        );
    }
}

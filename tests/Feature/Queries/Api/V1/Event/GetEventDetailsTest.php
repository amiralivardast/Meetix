<?php

namespace Tests\Feature\Queries\Api\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Queries\Api\V1\Event\GetEventDetails;
use Tests\Feature\Api\V1\Event\EventTestCase;

class GetEventDetailsTest extends EventTestCase
{
    public function test_public_event_details_include_only_active_ticket_types(): void
    {
        $event = $this->makeEvent();
        $active = $this->makeTicketType($event, ['name' => 'Active']);
        $this->makeTicketType($event, ['name' => 'Inactive', 'is_active' => false]);
        $query = $this->app->make(GetEventDetails::class);

        $result = $query->execute((string) $event->id, null);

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

        $ownerResult = $query->execute((string) $event->id, $owner);
        $adminResult = $query->execute(
            (string) $event->id,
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

        $this->assertNull($query->execute('999999', null));
        $this->assertNull($query->execute((string) $unpublished->id, null));
        $this->assertNull($query->execute((string) $noActiveTypes->id, null));
    }
}

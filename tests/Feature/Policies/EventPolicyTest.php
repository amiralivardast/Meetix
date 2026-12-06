<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\Event;

class EventPolicyTest extends PolicyTestCase
{
    public function test_only_admin_and_event_owner_can_manage_ticket_types(): void
    {
        $event = new Event(['organizer_id' => 10]);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('manageTicketTypes', $event));
        $this->assertTrue($this->makePolicyUser(UserRole::ORGANIZER, 10)->can('manageTicketTypes', $event));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER, 11)->can('manageTicketTypes', $event));
        $this->assertFalse($this->makePolicyUser(UserRole::CUSTOMER)->can('manageTicketTypes', $event));
    }
}

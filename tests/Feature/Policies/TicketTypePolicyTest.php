<?php

namespace Tests\Feature\Policies;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\Gate;

class TicketTypePolicyTest extends PolicyTestCase
{
    public function test_active_ticket_types_follow_event_visibility_for_each_role(): void
    {
        $publishedEvent = new Event([
            'organizer_id' => 10,
            'status' => EventStatus::PUBLISHED,
        ]);
        $ticketType = new TicketType(['is_active' => true]);
        $ticketType->setRelation('event', $publishedEvent);

        $this->assertTrue(Gate::forUser(null)->allows('view', $ticketType));

        foreach (UserRole::cases() as $role) {
            $this->assertTrue($this->makePolicyUser($role)->can('view', $ticketType));
        }

        $ticketType->setAttribute('is_active', false);

        $this->assertFalse(Gate::forUser(null)->allows('view', $ticketType));

        foreach (UserRole::cases() as $role) {
            $canManage = $role === UserRole::ADMIN || $role === UserRole::ORGANIZER;

            $this->assertSame(
                $canManage,
                $this->makePolicyUser($role, $role === UserRole::ORGANIZER ? 10 : 11)
                    ->can('view', $ticketType)
            );
        }

        $privateEvent = new Event([
            'organizer_id' => 10,
            'status' => EventStatus::PENDING,
        ]);
        $ticketType->setAttribute('is_active', true);
        $ticketType->setRelation('event', $privateEvent);

        $this->assertTrue($this->makePolicyUser(UserRole::ADMIN)->can('view', $ticketType));
        $this->assertTrue($this->makePolicyUser(UserRole::ORGANIZER, 10)->can('view', $ticketType));
        $this->assertFalse($this->makePolicyUser(UserRole::ORGANIZER, 11)->can('view', $ticketType));
        $this->assertFalse($this->makePolicyUser(UserRole::CUSTOMER)->can('view', $ticketType));
        $this->assertFalse(Gate::forUser(null)->allows('view', $ticketType));
    }

    public function test_only_admin_can_create_or_update_ticket_types(): void
    {
        $ticketType = new TicketType();

        foreach (UserRole::cases() as $role) {
            $user = $this->makePolicyUser($role);
            $expected = $role === UserRole::ADMIN;

            $this->assertSame($expected, $user->can('create', TicketType::class));
            $this->assertSame($expected, $user->can('update', $ticketType));
        }
    }

    public function test_admin_can_update_and_delete_ticket_types_only_for_non_final_events(): void
    {
        $admin = $this->makePolicyUser(UserRole::ADMIN);
        $ticketType = new TicketType;
        $ticketType->setRelation('event', new Event([
            'status' => EventStatus::PUBLISHED,
        ]));

        $this->assertTrue($admin->can('update', $ticketType));
        $this->assertTrue($admin->can('delete', $ticketType));

        foreach ([EventStatus::CANCELLED, EventStatus::COMPLETED] as $status) {
            $ticketType->setRelation('event', new Event(['status' => $status]));

            $this->assertFalse($admin->can('update', $ticketType));
            $this->assertFalse($admin->can('delete', $ticketType));
        }
    }

    public function test_non_admin_cannot_update_or_delete_ticket_types_even_if_event_is_editable(): void
    {
        $ticketType = new TicketType;
        $ticketType->setRelation('event', new Event([
            'status' => EventStatus::PUBLISHED,
        ]));

        foreach ([UserRole::CUSTOMER, UserRole::ORGANIZER] as $role) {
            $user = $this->makePolicyUser($role);

            $this->assertFalse($user->can('update', $ticketType));
            $this->assertFalse($user->can('delete', $ticketType));
        }
    }
}

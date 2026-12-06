<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Models\OrganizerRequest;

class OrganizerRequestPolicyTest extends PolicyTestCase
{
    public function test_only_admin_can_view_all_and_review_organizer_requests(): void
    {
        foreach (UserRole::cases() as $role) {
            $user = $this->makePolicyUser($role);
            $expected = $role === UserRole::ADMIN;

            $this->assertSame($expected, $user->can('viewAll', OrganizerRequest::class));
            $this->assertSame($expected, $user->can('approveAny', OrganizerRequest::class));
            $this->assertSame($expected, $user->can('rejectAny', OrganizerRequest::class));
        }
    }

    public function test_customers_can_create_and_cancel_while_only_owners_and_admins_can_view(): void
    {
        $request = new OrganizerRequest(['user_id' => 10]);

        foreach (UserRole::cases() as $role) {
            $user = $this->makePolicyUser($role, 10);

            $this->assertSame($role === UserRole::CUSTOMER, $user->can('create', OrganizerRequest::class));
            $this->assertSame($role === UserRole::CUSTOMER, $user->can('cancelOwn', OrganizerRequest::class));
            $this->assertTrue($user->can('view', $request));
        }

        $otherOrganizer = $this->makePolicyUser(UserRole::ORGANIZER, 11);
        $this->assertFalse($otherOrganizer->can('view', $request));
    }
}

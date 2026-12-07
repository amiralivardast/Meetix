<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

class UserPolicyTest extends PolicyTestCase
{
    public function test_profile_is_visible_only_to_its_active_owner(): void
    {
        $activeUser = $this->makePolicyUser(UserRole::CUSTOMER, 10, UserStatus::ACTIVE);
        $suspendedUser = $this->makePolicyUser(UserRole::CUSTOMER, 10, UserStatus::SUSPENDED);
        $otherUser = $this->makePolicyUser(UserRole::CUSTOMER, 11, UserStatus::ACTIVE);

        $this->assertTrue($activeUser->can('viewProfile', $activeUser));
        $this->assertFalse($suspendedUser->can('viewProfile', $suspendedUser));
        $this->assertFalse($otherUser->can('viewProfile', $activeUser));
    }

    public function test_user_management_policies_are_admin_only_and_protect_admin_accounts(): void
    {
        $admin = $this->makePolicyUser(UserRole::ADMIN, 1);
        $otherAdmin = $this->makePolicyUser(UserRole::ADMIN, 2);
        $customer = $this->makePolicyUser(UserRole::CUSTOMER, 3);
        $organizer = $this->makePolicyUser(UserRole::ORGANIZER, 4);

        $this->assertTrue($admin->can('viewAny', User::class));
        $this->assertFalse($customer->can('viewAny', User::class));
        $this->assertFalse($organizer->can('viewAny', User::class));

        $this->assertTrue($admin->can('adminView', $customer));
        $this->assertTrue($admin->can('adminView', $otherAdmin));
        $this->assertFalse($customer->can('adminView', $customer));

        $this->assertTrue($admin->can('adminUpdate', $customer));
        $this->assertTrue($admin->can('adminUpdate', $organizer));
        $this->assertFalse($admin->can('adminUpdate', $otherAdmin));
        $this->assertFalse($admin->can('adminUpdate', $admin));
        $this->assertFalse($customer->can('adminUpdate', $organizer));

        $this->assertTrue($customer->can('view', $customer));
        $this->assertFalse($customer->can('view', $organizer));
        $this->assertTrue($admin->can('view', $organizer));
        $this->assertTrue($customer->can('update', $customer));
        $this->assertFalse($customer->can('update', $organizer));
        $this->assertTrue($admin->can('update', $organizer));
        $this->assertTrue($admin->can('update', $admin));
        $this->assertFalse($admin->can('update', $otherAdmin));

        $this->assertFalse($admin->can('delete', $otherAdmin));
        $this->assertFalse($admin->can('delete', $admin));
        $this->assertTrue($admin->can('delete', $customer));
        $this->assertFalse($customer->can('delete', $organizer));
    }
}

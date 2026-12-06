<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;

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
}

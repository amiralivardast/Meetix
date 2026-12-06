<?php

namespace Tests\Feature\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Tests\TestCase;

abstract class PolicyTestCase extends TestCase
{
    protected function makePolicyUser(
        UserRole $role,
        int $id = 1,
        UserStatus $status = UserStatus::ACTIVE
    ): User {
        $user = new User();
        $user->setAttribute('id', $id);
        $user->setAttribute('role', $role);
        $user->setAttribute('status', $status);

        return $user;
    }
}

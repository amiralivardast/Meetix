<?php

namespace Tests\Feature\Api\V1\AdminUser;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class AdminUserTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(
        UserRole $role = UserRole::CUSTOMER,
        UserStatus $status = UserStatus::ACTIVE,
        array $attributes = []
    ): User {
        return User::factory()->create([
            'role' => $role,
            'status' => $status,
            ...$attributes,
        ]);
    }

    protected function admin(): User
    {
        return $this->makeUser(UserRole::ADMIN);
    }
}

<?php

namespace Tests\Feature\Api\V1\OrganizerRequest;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class OrganizerRequestTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(UserRole $role = UserRole::CUSTOMER): User
    {
        return User::factory()->create(['role' => $role]);
    }

    protected function makeUserWithVerifiedPhone(
        UserRole $role = UserRole::CUSTOMER
    ): User {
        $user = $this->makeUser($role);
        $user->forceFill([
            'phone' => '09123456789',
            'phone_verified_at' => now(),
        ])->save();

        return $user;
    }

    protected function makeOrganizerRequest(
        User $owner,
        OrganizerRequestStatus $status = OrganizerRequestStatus::PENDING,
        array $attributes = []
    ): OrganizerRequest {
        return OrganizerRequest::create([
            'user_id' => $owner->id,
            'message' => 'I want to organize technology events.',
            'status' => $status,
            ...$attributes,
        ]);
    }

    protected function validMessage(): string
    {
        return 'I want to organize community technology events.';
    }
}

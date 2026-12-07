<?php

namespace Tests\Feature\Api\V1\UserAccessAudit;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Models\UserAccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class UserAccessAuditTestCase extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(
        UserRole $role = UserRole::CUSTOMER,
        UserStatus $status = UserStatus::ACTIVE
    ): User {
        return User::factory()->create([
            'role' => $role,
            'status' => $status,
        ]);
    }

    protected function makeAudit(
        User $actor,
        User $subject,
        string $eventType = UserAccessAudit::EVENT_ACCESS_UPDATED,
        array $changes = ['role' => ['from' => 'customer', 'to' => 'organizer']],
        ?string $createdAt = null
    ): UserAccessAudit {
        $audit = UserAccessAudit::create([
            'actor_id' => $actor->id,
            'subject_id' => $subject->id,
            'event_type' => $eventType,
            'changes' => $changes,
        ]);

        if ($createdAt !== null) {
            $audit->forceFill(['created_at' => $createdAt])->save();
        }

        return $audit->refresh();
    }
}

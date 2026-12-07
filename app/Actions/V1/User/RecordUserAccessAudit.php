<?php

namespace App\Actions\V1\User;

use App\Models\User;
use App\Models\UserAccessAudit;

class RecordUserAccessAudit
{
    public function execute(
        User $actor,
        User $subject,
        array $changes,
        string $eventType = UserAccessAudit::EVENT_ACCESS_UPDATED
    ): UserAccessAudit {
        return UserAccessAudit::create([
            'actor_id' => $actor->id,
            'subject_id' => $subject->id,
            'event_type' => $eventType,
            'changes' => $changes,
        ]);
    }
}

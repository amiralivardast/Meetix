<?php

namespace App\Actions\V1\User;

use App\Enums\OrganizerRequestStatus;
use App\Models\OrganizerRequest;
use App\Models\User;

class RejectPendingOrganizerRequestsAfterRoleChange
{
    public const REJECTION_REASON = 'This request was rejected because an administrator changed the account role before review.';

    public function execute(User $subject, User $admin): int
    {
        $now = now();

        return OrganizerRequest::query()
            ->where('user_id', $subject->id)
            ->where('status', OrganizerRequestStatus::PENDING->value)
            ->update([
                'status' => OrganizerRequestStatus::REJECTED->value,
                'rejection_reason' => self::REJECTION_REASON,
                'reviewed_by' => $admin->id,
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);
    }
}

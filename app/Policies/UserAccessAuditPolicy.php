<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserAccessAudit;

class UserAccessAuditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->hasAdminAccess();
    }

    public function view(User $user, UserAccessAudit $audit): bool
    {
        return $user->role->hasAdminAccess();
    }
}

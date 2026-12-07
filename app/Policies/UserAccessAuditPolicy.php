<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\UserAccessAudit;

class UserAccessAuditPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function view(User $user, UserAccessAudit $audit): bool
    {
        return $user->role === UserRole::ADMIN;
    }
}

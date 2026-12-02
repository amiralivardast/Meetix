<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function view(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            || $user->id === $targetUser->id;
    }

    public function update(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            || $user->id === $targetUser->id;
    }

    public function delete(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            && $user->id !== $targetUser->id;
    }
}

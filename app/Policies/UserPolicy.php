<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function viewProfile(User $user, User $profile): Response
    {
        return $user->id === $profile->id && $profile->status === UserStatus::ACTIVE
            ? Response::allow()
            : Response::deny('You do not have permission to access this resource.');
    }

    public function viewAny(User $user): bool
    {
        return $user->role->hasAdminAccess();
    }

    public function view(User $user, User $targetUser): bool
    {
        return $user->role->hasAdminAccess()
            || $user->id === $targetUser->id;
    }

    public function update(User $user, User $targetUser): bool
    {
        return $user->id === $targetUser->id
            || ($user->role->hasAdminAccess()
                && ($targetUser->role !== UserRole::PLATFORM_OWNER || $user->role === UserRole::PLATFORM_OWNER)
                && ($targetUser->role !== UserRole::ADMIN || $user->role === UserRole::PLATFORM_OWNER));
    }

    public function adminView(User $user, User $targetUser): bool
    {
        return $user->role->hasAdminAccess();
    }

    public function adminUpdate(User $user, User $targetUser): bool
    {
        return $user->role->hasAdminAccess()
            && ($targetUser->role !== UserRole::PLATFORM_OWNER || $user->role === UserRole::PLATFORM_OWNER)
            && ($targetUser->role !== UserRole::ADMIN || $user->role === UserRole::PLATFORM_OWNER)
            && $user->id !== $targetUser->id;
    }

    public function delete(User $user, User $targetUser): bool
    {
        return $user->role->hasAdminAccess()
            && ($targetUser->role !== UserRole::PLATFORM_OWNER || $user->role === UserRole::PLATFORM_OWNER)
            && ($targetUser->role !== UserRole::ADMIN || $user->role === UserRole::PLATFORM_OWNER)
            && $user->id !== $targetUser->id;
    }

    public function deleteOwnAccount(User $user): Response
    {
        return $user->role->hasAdminAccess()
            ? Response::deny('Admin and platform owner accounts cannot be deleted.')
            : Response::allow();
    }
}

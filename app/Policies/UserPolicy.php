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
        return $user->role === UserRole::ADMIN;
    }

    public function view(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            || $user->id === $targetUser->id;
    }

    public function update(User $user, User $targetUser): bool
    {
        return $user->id === $targetUser->id
            || ($user->role === UserRole::ADMIN
                && $targetUser->role !== UserRole::ADMIN);
    }

    public function adminView(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function adminUpdate(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            && $targetUser->role !== UserRole::ADMIN
            && $user->id !== $targetUser->id;
    }

    public function delete(User $user, User $targetUser): bool
    {
        return $user->role === UserRole::ADMIN
            && $targetUser->role !== UserRole::ADMIN
            && $user->id !== $targetUser->id;
    }
}

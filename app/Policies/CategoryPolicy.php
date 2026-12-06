<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use App\Enums\UserRole;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function viewAnyInactive(?User $user): bool
    {
        return $user?->role === UserRole::ADMIN;
    }

    public function view(?User $user, Category $category): bool
    {
        return $category->is_active
            || $user?->role === UserRole::ADMIN;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function update(User $user, Category $category): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function updateAny(User $user): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('Only administrators can update categories.');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function deleteAny(User $user): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('You do not have permission to delete categories.');
    }
}

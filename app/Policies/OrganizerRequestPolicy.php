<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OrganizerRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function viewAll(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function view(User $user, OrganizerRequest $organizerRequest): Response
    {
        return $user->role === UserRole::ADMIN
            || $organizerRequest->user_id === $user->id
            ? Response::allow()
            : Response::deny('You do not have permission to access this organizer request.');
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::CUSTOMER;
    }

    public function review(User $user, OrganizerRequest $organizerRequest): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function approveAny(User $user): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('You do not have permission to approve organizer requests.');
    }

    public function rejectAny(User $user): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('You do not have permission to reject organizer requests.');
    }

    public function cancelOwn(User $user): Response
    {
        return $user->role === UserRole::CUSTOMER
            ? Response::allow()
            : Response::deny('Only customers can cancel organizer requests.');
    }

    public function delete(User $user, OrganizerRequest $organizerRequest): bool
    {
        return $user->role === UserRole::CUSTOMER
            && $organizerRequest->user_id === $user->id;
    }
}

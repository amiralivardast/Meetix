<?php

namespace App\Policies;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;

class OrganizerRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, OrganizerRequest $organizerRequest): bool
    {
        return $user->role === UserRole::ADMIN
            || $organizerRequest->user_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::CUSTOMER;
    }

    public function review(User $user, OrganizerRequest $organizerRequest): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function delete(User $user, OrganizerRequest $organizerRequest): bool
    {
        return $user->role === UserRole::CUSTOMER
            && $organizerRequest->user_id === $user->id
            && $organizerRequest->status === OrganizerRequestStatus::PENDING;
    }
}

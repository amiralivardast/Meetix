<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\EventSubmission;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class EventSubmissionPolicy
{
    public function viewAny(User $user): Response
    {
        return $user->role->hasAdminAccess()
            ? Response::allow()
            : Response::deny('You are not authorized to view event submissions.');
    }

    public function viewOwn(User $user): Response
    {
        return in_array($user->role, [UserRole::ORGANIZER, UserRole::ADMIN, UserRole::PLATFORM_OWNER], true)
            ? Response::allow()
            : Response::deny('Only organizers and administrators can view their event submissions.');
    }

    public function view(User $user, EventSubmission $submission): bool
    {
        return $user->role->hasAdminAccess()
            || $submission->submitted_by === $user->id;
    }

    public function approveAny(User $user): Response
    {
        return $user->role->hasAdminAccess()
            ? Response::allow()
            : Response::deny('You are not authorized to approve event submissions.');
    }

    public function approve(User $user, EventSubmission $submission): Response
    {
        if (! $user->role->hasAdminAccess()) {
            return Response::deny('You are not authorized to approve event submissions.');
        }

        return $submission->submitted_by !== $user->id
            ? Response::allow()
            : Response::deny('You cannot approve your own event submission.');
    }

    public function rejectAny(User $user): Response
    {
        return $user->role->hasAdminAccess()
            ? Response::allow()
            : Response::deny('You are not authorized to reject event submissions.');
    }

    public function reject(User $user, EventSubmission $submission): bool
    {
        return $user->role->hasAdminAccess();
    }
}

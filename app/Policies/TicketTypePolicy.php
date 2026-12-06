<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TicketType;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

class TicketTypePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, TicketType $ticketType): bool
    {
        $gate = Gate::forUser($user);

        return $gate->allows('view', $ticketType->event)
            && (
                $ticketType->is_active ||
                ($user !== null && $gate->allows('manageTicketTypes', $ticketType->event))
            );
    }

    public function create(User $user): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('Only administrators can create ticket types.');
    }

    public function update(User $user, TicketType $ticketType): Response
    {
        return $user->role === UserRole::ADMIN
            ? Response::allow()
            : Response::deny('Only administrators can update ticket types.');
    }

    public function delete(User $user, TicketType $ticketType): bool
    {
        return $user->role === UserRole::ADMIN;
    }
}

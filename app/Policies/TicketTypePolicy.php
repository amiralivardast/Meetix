<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\TicketType;
use App\Models\User;

class TicketTypePolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user, TicketType $ticketType): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::ADMIN
            || $user->role === UserRole::ORGANIZER;
    }

    public function update(User $user, TicketType $ticketType): bool
    {
        return $user->role === UserRole::ADMIN ||
            (
                $user->role === UserRole::ORGANIZER &&
                $ticketType->event?->organizer_id === $user->id
            );
    }

    public function delete(User $user, TicketType $ticketType): bool
    {
        return $user->role === UserRole::ADMIN ||
            (
                $user->role === UserRole::ORGANIZER &&
                $ticketType->event?->organizer_id === $user->id
            );
    }
}

<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Ticket;
use App\Models\User;

class TicketPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Ticket $ticket): bool
    {
        $booking = $ticket->bookingItem?->booking;

        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::CUSTOMER
                && $booking?->user_id === $user->id
            )
            || (
                $user->role === UserRole::ORGANIZER
                && $booking?->event?->organizer_id === $user->id
            );
    }

    public function checkIn(User $user, Ticket $ticket): bool
    {
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::ORGANIZER
                && $ticket->bookingItem?->booking?->event?->organizer_id === $user->id
            );
    }
}

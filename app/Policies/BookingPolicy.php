<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Booking;
use App\Models\Event;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::CUSTOMER
                && $booking->user_id === $user->id
            )
            || (
                $user->role === UserRole::ORGANIZER
                && $booking->event?->organizer_id === $user->id
            );
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::CUSTOMER;
    }

    public function viewBookings(User $user, Event $event): bool
    {
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::ORGANIZER
                && $event->organizer_id === $user->id
            );
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::CUSTOMER
                && $booking->user_id === $user->id
            );
    }
}

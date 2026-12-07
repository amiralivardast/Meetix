<?php

namespace App\Policies;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    // Public event listing.
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function favorite(User $user, Event $event): bool
    {
        return $event->status === EventStatus::PUBLISHED
            && $event->ticketTypes()
                ->where('is_active', true)
                ->exists();
    }

    // User's own events: Organizer or Admin.
    public function viewOwn(User $user): bool
    {
        return in_array($user->role, [
            UserRole::ORGANIZER,
            UserRole::ADMIN,
        ], true);
    }

    // All events: Admin only.
    public function manageAny(User $user): bool
    {
        return $user->role === UserRole::ADMIN;
    }

    public function manageTicketTypes(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

    public function view(?User $user, Event $event): bool
    {
        if ($event->status === EventStatus::PUBLISHED) {
            return true;
        }

        if (!$user) {
            return false;
        }

        if ($user->role === UserRole::ADMIN) {
            return true;
        }

        return $user->role === UserRole::ORGANIZER
            && $event->organizer_id === $user->id;
    }

    public function create(User $user): bool
    {
        return in_array($user->role, [
            UserRole::ADMIN,
            UserRole::ORGANIZER,
        ], true);
    }

    public function update(User $user, Event $event): bool
    {
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::ORGANIZER
                && $event->organizer_id === $user->id
            );
    }

    public function delete(User $user, Event $event): bool
    {
        return $this->update($user, $event);
    }

}

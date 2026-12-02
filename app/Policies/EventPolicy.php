<?php

namespace App\Policies;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Event $event): bool
    {
        return $event->status === EventStatus::PUBLISHED
            || $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::ORGANIZER
                && $event->organizer_id === $user->id
            );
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
        return $user->role === UserRole::ADMIN
            || (
                $user->role === UserRole::ORGANIZER
                && $event->organizer_id === $user->id
            );
    }

    public function approve(User $user, Event $event): bool
    {
        return $user->role === UserRole::ADMIN;
    }
}

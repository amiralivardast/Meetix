<?php

namespace App\Policies;

use App\Enums\EventStatus;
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
        if ($user->role !== UserRole::ADMIN) {
            return Response::deny('Only administrators can update ticket types.');
        }

        if ($this->eventIsFinal($ticketType)) {
            return Response::deny(
                'Ticket types cannot be changed for cancelled or completed events.'
            );
        }

        return Response::allow();
    }

    public function delete(User $user, TicketType $ticketType): bool|Response
    {
        if ($user->role !== UserRole::ADMIN) {
            return false;
        }

        if ($this->eventIsFinal($ticketType)) {
            return Response::deny(
                'Ticket types cannot be changed for cancelled or completed events.'
            );
        }

        return true;
    }

    private function eventIsFinal(TicketType $ticketType): bool
    {
        $event = $ticketType->event;

        return $event !== null && in_array($event->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true);
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AddEventToFavorites
{
    public function execute(User $user, Event $event): bool
    {
        return DB::transaction(function () use ($user, $event) {
            $event = Event::query()
                ->lockForUpdate()
                ->findOrFail($event->id);

            if (
                $event->status !== EventStatus::PUBLISHED
                || ! $event->ticketTypes()->where('is_active', true)->exists()
            ) {
                throw ValidationException::withMessages([
                    'event' => ['Only public events with active ticket types can be favorited.'],
                ]);
            }

            return DB::table('event_favorites')->insertOrIgnore([
                'user_id' => $user->id,
                'event_id' => $event->id,
                'created_at' => now(),
            ]) === 1;
        });
    }
}

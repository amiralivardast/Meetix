<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RemoveEventFromFavorites
{
    public function execute(User $user, Event $event): void
    {
        DB::table('event_favorites')
            ->where('user_id', $user->id)
            ->where('event_id', $event->id)
            ->delete();
    }
}

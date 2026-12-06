<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use Illuminate\Validation\ValidationException;

class DeleteEvent
{
    public function execute(Event $event): void
    {
        if ($event->bookings()->exists()) {
            throw ValidationException::withMessages([
                'event' => [
                    'Events with booking history cannot be deleted.',
                ],
            ]);
        }

        if ($event->submissions()->exists()) {
            throw ValidationException::withMessages([
                'event' => [
                    'Events with submission history cannot be deleted.',
                ],
            ]);
        }

        $event->delete();
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Str;

class UpdateEvent
{
    public function execute(
        User $user,
        Event $event,
        array $data
    ): Event {
        if (isset($data['title']) && $data['title'] !== $event->title) {
            $baseSlug = Str::slug($data['title']);
            $slug = $baseSlug;
            $counter = 1;

            while (
                Event::where('slug', $slug)
                    ->where('id', '!=', $event->id)
                    ->exists()
            ) {
                $slug = $baseSlug . '-' . $counter++;
            }

            $data['slug'] = $slug;
        }

        if ($user->role === UserRole::ORGANIZER) {
            $data['status'] = EventStatus::PENDING;
            $data['approved_by'] = null;
            $data['approved_at'] = null;
            $data['rejection_reason'] = null;
        }

        $event->update($data);

        return $event->refresh();
    }
}

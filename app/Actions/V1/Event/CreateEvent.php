<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Str;

class CreateEvent
{
    public function execute(User $user, array $data): Event
    {
        $baseSlug = Str::slug($data['title']);
        $slug = $baseSlug;
        $counter = 1;

        while (Event::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return Event::create([
            ...$data,
            'slug' => $slug,
            'organizer_id' => $user->id,
            'status' => EventStatus::PENDING,
        ]);
    }
}

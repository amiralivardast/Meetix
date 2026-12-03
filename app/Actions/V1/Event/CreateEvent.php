<?php

namespace App\Actions\V1\Event;

use App\Enums\EventStatus;
use App\Enums\UserRole;
use App\Models\Event;
use App\Models\User;
use Illuminate\Support\Str;

class CreateEvent
{
    public function execute(array $data, User $user): Event
    {
        $isAdmin = $user->role === UserRole::ADMIN;

        $baseSlug = Str::slug($data['title']);
        $slug = $baseSlug;
        $counter = 1;

        while (Event::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return Event::create([
            ...$data,

            'organizer_id' => $user->id,
            'slug' => $slug,

            'status' => $isAdmin
                ? EventStatus::PUBLISHED
                : EventStatus::PENDING,

            // رویداد ادمین نیاز به تأیید جداگانه ندارد
            'approved_by' => null,
            'approved_at' => null,
        ]);
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Models\Event;

class GenerateUniqueEventSlug
{
    public function execute(string $baseSlug, ?Event $except = null): string
    {
        $slug = $baseSlug;
        $counter = 1;

        while (
            Event::query()
                ->where('slug', $slug)
                ->when($except, fn ($query) => $query->where('id', '!=', $except->id))
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter++;
        }

        return $slug;
    }
}

<?php

namespace App\Actions\V1\Event;

use App\Models\EventImage;
use Illuminate\Support\Collection;

class NormalizeEventImagePositions
{
    /**
     * @param  Collection<int, EventImage>  $images
     */
    public function execute(Collection $images): void
    {
        foreach ($images->values() as $position => $image) {
            if ($image->position !== $position) {
                $image->update(['position' => $position]);
            }
        }
    }
}

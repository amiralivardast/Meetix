<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class EventImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'ulid' => $this->ulid,
            'url' => $this->event_submission_id !== null
                ? route('api.v1.event-images.show', ['eventImage' => $this->ulid])
                : Storage::disk('public')->url($this->path),
            'position' => $this->position,
            'is_primary' => $this->position === 0,
        ];
    }
}

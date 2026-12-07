<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserAccessAuditResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'subject_id' => $this->subject_id,
            'event_type' => $this->event_type,
            'changes' => $this->changes,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}

<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventSubmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ulid' => $this->ulid,

            'attributes' => [
                'submitted_by' => $this->submitted_by,
                'type' => $this->type->value,
                'status' => $this->status->value,
                'snapshot' => $this->snapshot,
                'rejection_reason' => $this->rejection_reason,
                'submitted_at' => $this->submitted_at?->toISOString(),
                'reviewed_at' => $this->reviewed_at?->toISOString(),
                'cancelled_at' => $this->cancelled_at?->toISOString(),
            ],

            'relationships' => [
                'event' => [
                    'id' => $this->event_id,
                ],

                'submitter' => $this->whenLoaded('submitter', function () {
                    return [
                        'id' => $this->submitter?->id,
                        'name' => $this->submitter?->name,
                    ];
                }),

                'reviewer' => $this->whenLoaded('reviewer', function () {
                    return [
                        'id' => $this->reviewer?->id,
                        'name' => $this->reviewer?->name,
                    ];
                }),
            ],
        ];
    }
}

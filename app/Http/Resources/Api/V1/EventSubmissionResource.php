<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventSubmissionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $snapshot = $this->snapshot;
        $eventImages = $this->event?->images ?? collect();
        $snapshot['images'] = collect($snapshot['images'] ?? [])
            ->map(function (string $ulid, int $position) use ($eventImages, $request): ?array {
                $image = $eventImages->firstWhere('ulid', $ulid);

                if (! $image) {
                    return null;
                }

                return [
                    ...EventImageResource::make($image)->resolve($request),
                    'position' => $position,
                    'is_primary' => $position === 0,
                ];
            })
            ->filter()
            ->values()
            ->all();

        return [
            'id' => $this->id,
            'ulid' => $this->ulid,

            'attributes' => [
                'submitted_by' => $this->submitted_by,
                'type' => $this->type->value,
                'status' => $this->status->value,
                'snapshot' => $snapshot,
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

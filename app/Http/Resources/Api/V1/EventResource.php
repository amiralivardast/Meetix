<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class EventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,

            'attributes' => [
                'title' => $this->title,
                'slug' => $this->slug,
                'description' => $this->description,
                'location' => $this->location,

                'start_at' => $this->start_at?->toISOString(),
                'end_at' => $this->end_at?->toISOString(),

                'status' => $this->status->value,

                'rejection_reason' => $this->rejection_reason,

                'approved_at' => $this->approved_at?->toISOString(),

                'created_at' => $this->created_at?->toISOString(),

                'image_url' => $this->whenLoaded(
                    'publishedImages',
                    fn () => $this->publishedImages->first()
                        ? Storage::disk('public')->url($this->publishedImages->first()->path)
                        : null
                ),
            ],

            'relationships' => [
                'category' => CategoryResource::make(
                    $this->whenLoaded('category')
                ),

                'ticket_types' => TicketTypeResource::collection(
                    $this->whenLoaded('ticketTypes')
                ),

                'images' => EventImageResource::collection(
                    $this->whenLoaded('publishedImages')
                ),

                'organizer' => $this->whenLoaded('organizer', function () {
                    return [
                        'id' => $this->organizer->id,
                        'name' => $this->organizer->name,
                    ];
                }),

                'pending_submission' => EventSubmissionResource::make(
                    $this->whenLoaded('pendingSubmission')
                ),
            ],
        ];
    }
}

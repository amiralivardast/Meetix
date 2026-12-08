<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'booking_number' => $this->booking_number,
            'attributes' => [
                'status' => $this->status->value,
                'total_amount' => $this->total_amount,
                'expires_at' => $this->expires_at?->toISOString(),
                'confirmed_at' => $this->confirmed_at?->toISOString(),
                'cancelled_at' => $this->cancelled_at?->toISOString(),
                'created_at' => $this->created_at?->toISOString(),
            ],
            'relationships' => [
                'event' => $this->whenLoaded('event', function () {
                    return [
                        'id' => $this->event?->id,
                        'slug' => $this->event?->slug,
                        'title' => $this->event?->title,
                        'status' => $this->event?->status?->value,
                        'start_at' => $this->event?->start_at?->toISOString(),
                    ];
                }),
                'customer' => $this->whenLoaded('user', function () {
                    return [
                        'id' => $this->user?->id,
                        'name' => $this->user?->name,
                        'email' => $this->user?->email,
                    ];
                }),
                'items' => BookingItemResource::collection(
                    $this->whenLoaded('items')
                ),
            ],
        ];
    }
}

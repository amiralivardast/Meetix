<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketTypeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ulid' => $this->ulid,

            'attributes' => [
                'name' => $this->name,
                'description' => $this->description,

                'price' => $this->price,
                'capacity' => $this->capacity,

                'reserved_quantity' => $this->reserved_quantity,

                'available_quantity' => max(
                    0,
                    $this->capacity - $this->reserved_quantity
                ),

                'is_sold_out' => $this->capacity <= $this->reserved_quantity,

                'sales_start_at' => $this->sales_start_at?->toISOString(),
                'sales_end_at' => $this->sales_end_at?->toISOString(),

                'is_active' => $this->is_active,

                'created_at' => $this->created_at?->toISOString(),
                'updated_at' => $this->updated_at?->toISOString(),
            ],

            'relationships' => [
                'event' => [
                    'id' => $this->event_id,
                ],
            ],
        ];
    }
}

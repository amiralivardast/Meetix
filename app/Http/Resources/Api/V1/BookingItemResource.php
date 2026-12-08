<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'attributes' => [
                'quantity' => $this->quantity,
                'unit_price' => $this->unit_price,
                'subtotal' => $this->subtotal,
            ],
            'relationships' => [
                'ticket_type' => $this->whenLoaded('ticketType', function () {
                    return [
                        'ulid' => $this->ticketType?->ulid,
                        'name' => $this->ticketType?->name,
                    ];
                }),
            ],
        ];
    }
}

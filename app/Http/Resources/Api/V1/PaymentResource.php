<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'attributes' => [
                'amount' => $this->amount,
                'method' => $this->method->value,
                'status' => $this->status->value,
                'transaction_id' => $this->transaction_id,
                'failure_reason' => $this->failure_reason,
                'paid_at' => $this->paid_at?->toISOString(),
                'created_at' => $this->created_at?->toISOString(),
            ],
            'relationships' => [
                'booking' => [
                    'booking_number' => $this->booking?->booking_number,
                    'status' => $this->booking?->status?->value,
                ],
            ],
        ];
    }
}

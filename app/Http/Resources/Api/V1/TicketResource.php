<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TicketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'ticket_code' => $this->ticket_code,
            'attributes' => [
                'status' => $this->status->value,
                'attendee_name' => $this->attendee_name,
                'attendee_email' => $this->attendee_email,
                'checked_in_at' => $this->checked_in_at?->toISOString(),
                'issued_at' => $this->created_at?->toISOString(),
            ],
            'relationships' => [
                'booking' => $this->whenLoaded('bookingItem', function () {
                    return [
                        'booking_number' => $this->bookingItem?->booking?->booking_number,
                    ];
                }),
                'event' => $this->whenLoaded('bookingItem', function () {
                    $event = $this->bookingItem?->booking?->event;

                    return $event ? [
                        'slug' => $event->slug,
                        'title' => $event->title,
                        'location' => $event->location,
                        'start_at' => $event->start_at?->toISOString(),
                        'end_at' => $event->end_at?->toISOString(),
                    ] : null;
                }),
                'ticket_type' => $this->whenLoaded('bookingItem', function () {
                    $ticketType = $this->bookingItem?->ticketType;

                    return $ticketType ? [
                        'ulid' => $ticketType->ulid,
                        'name' => $ticketType->name,
                    ] : null;
                }),
            ],
        ];
    }
}

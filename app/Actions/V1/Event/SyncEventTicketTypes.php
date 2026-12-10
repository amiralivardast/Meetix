<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class SyncEventTicketTypes
{
    public function execute(Event $event, array $ticketTypes): void
    {
        $submittedIds = [];

        foreach ($ticketTypes as $ticketType) {
            if (! empty($ticketType['id'])) {
                $model = $event->ticketTypes()
                    ->lockForUpdate()
                    ->find($ticketType['id']);

                if (! $model) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::TICKET_TYPES_UNAVAILABLE,
                        'ticket_types'
                    );
                }

                if ($ticketType['capacity'] < $model->reserved_quantity) {
                    throw ApiErrorException::forField(
                        ApiErrorCode::TICKET_CAPACITY_BELOW_RESERVED,
                        'ticket_types'
                    );
                }

                $model->update([
                    'name' => $ticketType['name'],
                    'description' => $ticketType['description'] ?? null,
                    'price' => $ticketType['price'],
                    'capacity' => $ticketType['capacity'],
                    'sales_start_at' => $ticketType['sales_start_at'],
                    'sales_end_at' => $ticketType['sales_end_at'],
                    'is_active' => $ticketType['is_active'] ?? true,
                ]);
            } else {
                $model = $event->ticketTypes()->create([
                    'name' => $ticketType['name'],
                    'description' => $ticketType['description'] ?? null,
                    'price' => $ticketType['price'],
                    'capacity' => $ticketType['capacity'],
                    'sales_start_at' => $ticketType['sales_start_at'],
                    'sales_end_at' => $ticketType['sales_end_at'],
                    'is_active' => $ticketType['is_active'] ?? true,
                ]);
            }

            $submittedIds[] = $model->id;
        }

        $event->ticketTypes()
            ->whereNotIn('id', $submittedIds)
            ->update(['is_active' => false]);
    }
}

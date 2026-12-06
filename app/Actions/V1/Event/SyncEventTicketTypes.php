<?php

namespace App\Actions\V1\Event;

use App\Models\Event;
use Illuminate\Validation\ValidationException;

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
                    throw ValidationException::withMessages([
                        'ticket_types' => [
                            'A ticket type does not belong to this event.',
                        ],
                    ]);
                }

                if ($ticketType['capacity'] < $model->reserved_quantity) {
                    throw ValidationException::withMessages([
                        'ticket_types' => [
                            'Capacity cannot be lower than reserved quantity.',
                        ],
                    ]);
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

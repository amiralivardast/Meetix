<?php

namespace App\Actions\V1\TicketType;

use App\Models\Event;
use App\Models\TicketType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpdateTicketType
{
    public function __construct(
        private readonly EnsureEventAllowsTicketTypeChanges $ensureEventAllowsChanges
    ) {}

    public function execute(
        TicketType $ticketType,
        array $data
    ): TicketType {
        return DB::transaction(function () use ($ticketType, $data) {
            $event = Event::query()->lockForUpdate()->findOrFail($ticketType->event_id);
            $this->ensureEventAllowsChanges->execute($event);

            $ticketType = TicketType::query()
                ->whereKey($ticketType->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                isset($data['capacity']) &&
                $data['capacity'] < $ticketType->reserved_quantity
            ) {
                throw ValidationException::withMessages([
                    'capacity' => [
                        'Capacity cannot be lower than reserved quantity.',
                    ],
                ]);
            }

            $ticketType->update($data);

            return $ticketType->refresh();
        });
    }
}

<?php

namespace App\Http\Requests\Api\V1\Event\Concerns;

use App\Models\Event;
use App\Models\TicketType;
use App\Rules\Iso8601DateTimeWithOffset;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

trait ValidatesEventTicketTypes
{
    protected function ticketTypeRules(): array
    {
        return [
            'ticket_types' => [
                'required',
                'array',
                'min:1',
            ],

            'ticket_types.*.id' => [
                'sometimes',
                'nullable',
                'integer',
            ],

            'ticket_types.*.name' => [
                'required',
                'string',
                'max:255',
                'distinct:ignore_case',
            ],

            'ticket_types.*.description' => [
                'nullable',
                'string',
            ],

            'ticket_types.*.price' => [
                'required',
                'integer',
                'min:0',
            ],

            'ticket_types.*.capacity' => [
                'required',
                'integer',
                'min:1',
            ],

            'ticket_types.*.sales_start_at' => [
                'required',
                'date',
                new Iso8601DateTimeWithOffset,
            ],

            'ticket_types.*.sales_end_at' => [
                'required',
                'date',
                new Iso8601DateTimeWithOffset,
                'after:ticket_types.*.sales_start_at',
            ],

            'ticket_types.*.is_active' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    protected function validateExistingTicketTypeNames(Validator $validator): void
    {
        $event = $this->route('event');
        $ticketTypes = $this->input('ticket_types');

        if (! $event instanceof Event || ! is_array($ticketTypes)) {
            return;
        }

        $existingTicketTypes = $event->ticketTypes()->get(['id', 'name']);

        foreach ($ticketTypes as $index => $ticketType) {
            if (
                ! is_array($ticketType)
                || ! is_string($ticketType['name'] ?? null)
                || $validator->errors()->has("ticket_types.{$index}.name")
            ) {
                continue;
            }

            $submittedId = isset($ticketType['id']) ? (int) $ticketType['id'] : null;
            $normalizedName = Str::lower($ticketType['name']);
            $nameIsUsedByAnotherType = $existingTicketTypes->contains(
                fn (TicketType $existingTicketType): bool => $existingTicketType->id !== $submittedId
                    && Str::lower($existingTicketType->name) === $normalizedName
            );

            if ($nameIsUsedByAnotherType) {
                $validator->errors()->add(
                    "ticket_types.{$index}.name",
                    'Ticket type names must be unique within an event.'
                );
            }
        }
    }

    public function messages(): array
    {
        return [
            'ticket_types.*.name.distinct' => 'Ticket type names must be unique within an event.',
        ];
    }
}

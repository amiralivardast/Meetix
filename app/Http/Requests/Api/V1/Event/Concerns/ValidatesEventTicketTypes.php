<?php

namespace App\Http\Requests\Api\V1\Event\Concerns;

use Illuminate\Validation\Rule;

trait ValidatesEventTicketTypes
{
    protected function ticketTypeRules(): array
    {
        return [
            'ticket_types' => [
                'required',
                'array',
                'min:1'
            ],

            'ticket_types.*.id' => [
                'sometimes',
                'nullable',
                'integer'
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
            ],

            'ticket_types.*.sales_end_at' => [
                'required',
                'date',
                'after:ticket_types.*.sales_start_at',
            ],

            'ticket_types.*.is_active' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'ticket_types.*.name.distinct' =>
            'Ticket type names must be unique within an event.',
        ];
    }
}

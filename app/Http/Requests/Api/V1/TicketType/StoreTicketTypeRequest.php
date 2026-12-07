<?php

namespace App\Http\Requests\Api\V1\TicketType;

use App\Enums\EventStatus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use App\Models\TicketType;
use Illuminate\Validation\Rule;

class StoreTicketTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        if (! $this->user()?->can('create', TicketType::class)) {
            throw new AuthorizationException(
                'Only administrators can create ticket types.'
            );
        }

        $event = $this->route('event');

        if (in_array($event->status, [
            EventStatus::CANCELLED,
            EventStatus::COMPLETED,
        ], true)) {
            throw new AuthorizationException(
                'Ticket types cannot be changed for cancelled or completed events.'
            );
        }

        return true;
    }

    public function rules(): array
    {
        $event = $this->route('event');

        return [
            'name' => [
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('ticket_types', 'name')
                    ->where('event_id', $event->id),
            ],

            'description' => [
                'nullable',
                'string',
                'max:2000',
            ],

            'price' => [
                'required',
                'integer',
                'min:0',
            ],

            'capacity' => [
                'required',
                'integer',
                'min:1',
            ],

            'sales_start_at' => [
                'required',
                'date',
            ],

            'sales_end_at' => [
                'required',
                'date',
                'after:sales_start_at',
            ],

            'is_active' => [
                'sometimes',
                'boolean',
            ],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Booking;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Booking::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:10'],
            'items.*' => ['required', 'array:ticket_type_ulid,quantity'],
            'items.*.ticket_type_ulid' => [
                'required',
                'string',
                'distinct:strict',
                Rule::exists('ticket_types', 'ulid'),
            ],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }
}

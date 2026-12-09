<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Http\Requests\Api\V1\Event\Concerns\ValidatesEventTicketTypes;
use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    use ValidatesEventTicketTypes;

    public function authorize(): bool
    {
        return $this->user()?->can('create', Event::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('is_active', true),
            ],

            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string'],
            'location' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date', 'after:now'],
            'end_at' => ['required', 'date', 'after:start_at'],
            'images' => ['sometimes', 'array', 'max:5'],
            'images.*' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],

            ...$this->ticketTypeRules(),

            'ticket_types.*.id' => ['prohibited'],
        ];
    }
}

<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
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
                Rule::exists('categories', 'id')
                    ->where('is_active', true),
            ],

            'title' => ['required', 'string', 'min:3', 'max:255'],

            'description' => ['required', 'string'],

            'location' => ['required', 'string', 'max:255'],

            'start_at' => ['required', 'date', 'after:now'],

            'end_at' => ['required', 'date', 'after:start_at'],
        ];
    }
}

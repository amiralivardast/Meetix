<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Models\Event;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('event')) ?? false;
    }

    public function rules(): array
    {
        return [
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('is_active', true),
            ],

            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],

            'description' => ['sometimes', 'required', 'string'],

            'location' => ['sometimes', 'required', 'string', 'max:255'],

            'start_at' => ['sometimes', 'required', 'date', 'after:now'],

            'end_at' => ['sometimes', 'required', 'date'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $event = $this->route('event');

                $startAt = $this->input(
                    'start_at',
                    $event->start_at
                );

                $endAt = $this->input(
                    'end_at',
                    $event->end_at
                );

                if (
                    strtotime($endAt) <= strtotime($startAt)
                ) {
                    $validator->errors()->add(
                        'end_at',
                        'The end date must be after the start date.'
                    );
                }
            },
        ];
    }
}

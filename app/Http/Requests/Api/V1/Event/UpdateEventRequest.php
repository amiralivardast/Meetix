<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Http\Requests\Api\V1\Concerns\NormalizesDateTimeInputs;
use App\Http\Requests\Api\V1\Event\Concerns\ValidatesEventTicketTypes;
use App\Rules\Iso8601DateTimeWithOffset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateEventRequest extends FormRequest
{
    use NormalizesDateTimeInputs;
    use ValidatesEventTicketTypes;

    protected function prepareForValidation(): void
    {
        $this->normalizeDateTimeFields(['start_at', 'end_at']);
        $this->normalizeNestedDateTimeFields('ticket_types', ['sales_start_at', 'sales_end_at']);
    }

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
                Rule::exists('categories', 'id')->where('is_active', true),
            ],

            'title' => ['sometimes', 'required', 'string', 'min:3', 'max:255'],
            'description' => ['sometimes', 'required', 'string'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'start_at' => ['sometimes', 'required', 'date', new Iso8601DateTimeWithOffset, 'after:now'],
            'end_at' => ['sometimes', 'required', 'date', new Iso8601DateTimeWithOffset],

            'ticket_types' => ['sometimes', 'required', 'array', 'min:1'],
            'ticket_types.*.id' => [
                'present',
                'nullable',
                'integer',
                Rule::exists('ticket_types', 'id'),
            ],
            'ticket_types.*.name' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'ticket_types.*.description' => ['nullable', 'string'],
            'ticket_types.*.price' => ['required', 'integer', 'min:0'],
            'ticket_types.*.capacity' => ['required', 'integer', 'min:1'],
            'ticket_types.*.sales_start_at' => ['required', 'date', new Iso8601DateTimeWithOffset],
            'ticket_types.*.sales_end_at' => [
                'required',
                'date',
                new Iso8601DateTimeWithOffset,
                'after:ticket_types.*.sales_start_at',
            ],
            'ticket_types.*.is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                $this->validateExistingTicketTypeNames($validator);

                if ($validator->errors()->hasAny(['start_at', 'end_at'])) {
                    return;
                }

                $event = $this->route('event');

                $startAt = $this->input('start_at', $event->start_at);
                $endAt = $this->input('end_at', $event->end_at);

                if (strtotime($endAt) <= strtotime($startAt)) {
                    $validator->errors()->add(
                        'end_at',
                        'The end date must be after the start date.'
                    );
                }
            },
        ];
    }
}

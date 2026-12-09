<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Http\Requests\Api\V1\Concerns\NormalizesDateTimeInputs;
use App\Http\Requests\Api\V1\Event\Concerns\ValidatesEventTicketTypes;
use App\Rules\Iso8601DateTimeWithOffset;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReplaceEventRequest extends FormRequest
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
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('is_active', true),
            ],

            'title' => ['required', 'string', 'min:3', 'max:255'],
            'description' => ['required', 'string'],
            'location' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date', new Iso8601DateTimeWithOffset, 'after:now'],
            'end_at' => ['required', 'date', new Iso8601DateTimeWithOffset, 'after:start_at'],

            ...$this->ticketTypeRules(),
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->validateExistingTicketTypeNames($validator);
            },
        ];
    }
}

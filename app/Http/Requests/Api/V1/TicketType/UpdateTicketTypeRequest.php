<?php

namespace App\Http\Requests\Api\V1\TicketType;

use App\Http\Requests\Api\V1\Concerns\NormalizesDateTimeInputs;
use App\Rules\Iso8601DateTimeWithOffset;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateTicketTypeRequest extends FormRequest
{
    use NormalizesDateTimeInputs;

    protected function prepareForValidation(): void
    {
        $this->normalizeDateTimeFields(['sales_start_at', 'sales_end_at']);
    }

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user) {
            throw new AuthorizationException(
                'Only administrators can update ticket types.'
            );
        }

        Gate::forUser($user)->authorize('update', $this->route('ticketType'));

        return true;
    }

    public function rules(): array
    {
        $ticketType = $this->route('ticketType');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'min:2',
                'max:255',
                Rule::unique('ticket_types', 'name')
                    ->where('event_id', $ticketType->event_id)
                    ->ignore($ticketType->id),
            ],

            'description' => [
                'sometimes',
                'nullable',
                'string',
                'max:2000',
            ],

            'price' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],

            'capacity' => [
                'sometimes',
                'required',
                'integer',
                'min:1',
            ],

            'sales_start_at' => [
                'sometimes',
                'required',
                'date',
                new Iso8601DateTimeWithOffset,
            ],

            'sales_end_at' => [
                'sometimes',
                'required',
                'date',
                new Iso8601DateTimeWithOffset,
            ],

            'is_active' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator) {
                if (
                    $validator->errors()->has('sales_start_at') ||
                    $validator->errors()->has('sales_end_at')
                ) {
                    return;
                }

                $ticketType = $this->route('ticketType');

                $startAt = $this->input(
                    'sales_start_at',
                    $ticketType->sales_start_at
                );

                $endAt = $this->input(
                    'sales_end_at',
                    $ticketType->sales_end_at
                );

                if (
                    $startAt &&
                    $endAt &&
                    Carbon::parse($endAt)->lessThanOrEqualTo(
                        Carbon::parse($startAt)
                    )
                ) {
                    $validator->errors()->add(
                        'sales_end_at',
                        'Sales end date must be after sales start date.'
                    );
                }
            },
        ];
    }
}

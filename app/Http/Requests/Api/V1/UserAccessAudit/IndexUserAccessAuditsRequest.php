<?php

namespace App\Http\Requests\Api\V1\UserAccessAudit;

use App\Models\UserAccessAudit;
use Carbon\Carbon;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class IndexUserAccessAuditsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', UserAccessAudit::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'actor_id' => ['sometimes', 'integer', 'min:1'],
            'subject_id' => ['sometimes', 'integer', 'min:1'],
            'event_type' => [
                'sometimes',
                'string',
                Rule::in(UserAccessAudit::EVENT_TYPES),
            ],
            'date_from' => ['sometimes', 'date'],
            'date_to' => ['sometimes', 'date'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if (
                $validator->errors()->has('date_from')
                || $validator->errors()->has('date_to')
                || ! $this->filled('date_from')
                || ! $this->filled('date_to')
            ) {
                return;
            }

            if (Carbon::parse($this->input('date_to'))->lt(Carbon::parse($this->input('date_from')))) {
                $validator->errors()->add(
                    'date_to',
                    'The end date must be on or after the start date.'
                );
            }
        });
    }
}

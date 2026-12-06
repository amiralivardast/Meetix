<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Models\EventSubmission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('rejectAny', EventSubmission::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => [
                'required',
                'string',
                'min:5',
                'max:2000',
            ],
        ];
    }
}

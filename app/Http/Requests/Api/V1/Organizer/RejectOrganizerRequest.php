<?php

namespace App\Http\Requests\Api\V1\Organizer;

use App\Models\OrganizerRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class RejectOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        Gate::authorize('rejectAny', OrganizerRequest::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => [
                'required',
                'string',
                'min:5',
                'max:1000',
            ],
        ];
    }
}

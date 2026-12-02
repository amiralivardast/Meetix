<?php

namespace App\Http\Requests\Api\V1\Organizer;

use Illuminate\Foundation\Http\FormRequest;

class RejectOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ];
    }
}

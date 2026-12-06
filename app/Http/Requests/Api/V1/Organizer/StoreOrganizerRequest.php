<?php

namespace App\Http\Requests\Api\V1\Organizer;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\OrganizerRequest;

class StoreOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', OrganizerRequest::class) ?? false;
    }

    public function rules(): array
    {
        return [
            'message' => [
                'required',
                'string',
                'min:20',
                'max:2000',
            ],
        ];
    }
}

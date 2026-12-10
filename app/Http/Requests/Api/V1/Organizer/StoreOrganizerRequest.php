<?php

namespace App\Http\Requests\Api\V1\Organizer;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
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

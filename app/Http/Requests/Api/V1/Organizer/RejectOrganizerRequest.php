<?php

namespace App\Http\Requests\Api\V1\Organizer;

use App\Enums\UserRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class RejectOrganizerRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user()?->role !== UserRole::ADMIN) {
            throw new AuthorizationException(
                'You do not have permission to reject organizer requests.'
            );
        }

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

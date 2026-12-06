<?php

namespace App\Http\Requests\Api\V1\Event;

use App\Enums\UserRole;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Http\FormRequest;

class RejectEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        if ($this->user()?->role !== UserRole::ADMIN) {
            throw new AuthorizationException(
                'You are not authorized to reject event submissions.'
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
                'max:2000',
            ],
        ];
    }
}

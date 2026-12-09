<?php

namespace App\Http\Requests\Api\V1\User;

use App\Models\User;
use App\Rules\RejectReservedEmailDomain;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RequestEmailChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('update', $user);
    }

    public function rules(): array
    {
        $user = $this->user();

        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                new RejectReservedEmailDomain,
                Rule::notIn([$user->email]),
                Rule::unique('users', 'email')->ignore($user),
                Rule::unique('users', 'pending_email')->ignore($user),
            ],
            'role' => ['prohibited'],
            'status' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'pending_email' => ['prohibited'],
        ];
    }
}

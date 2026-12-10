<?php

namespace App\Http\Requests\Api\V1\User;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('adminUpdate', $this->route('user')) ?? false;
    }

    public function rules(): array
    {
        return [
            'role' => ['sometimes', 'required', 'string', Rule::enum(UserRole::class)],
            'status' => ['sometimes', 'required', 'string', Rule::enum(UserStatus::class)],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->hasAny(['role', 'status'])) {
                $validator->errors()->add('user', 'Provide a role or status to update.');
            }
        });
    }
}

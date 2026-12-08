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
        $validator->after(function (Validator $validator) {
            if (! $this->hasAny(['role', 'status'])) {
                $validator->errors()->add('user', 'Provide a role or status to update.');

                return;
            }

            $target = $this->route('user');
            $role = $this->input('role', $target?->role?->value);
            $status = $this->input('status', $target?->status?->value);

            if (
                in_array($role, [UserRole::ADMIN->value, UserRole::PLATFORM_OWNER->value], true)
                && $status === UserStatus::SUSPENDED->value
            ) {
                $validator->errors()->add(
                    'status',
                    'An administrator account must remain active.'
                );
            }

            if (
                in_array($role, [UserRole::ADMIN->value, UserRole::PLATFORM_OWNER->value], true) &&
                $this->user()?->role !== UserRole::PLATFORM_OWNER
            ) {
                $validator->errors()->add('role', 'Only a platform owner can assign administrator access.');
            }
        });
    }
}

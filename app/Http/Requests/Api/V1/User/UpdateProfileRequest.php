<?php

namespace App\Http\Requests\Api\V1\User;

use App\Models\User;
use App\Support\IranianPhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->exists('phone')) {
            $this->merge([
                'phone' => IranianPhoneNumber::normalize($this->input('phone')),
            ]);
        }
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->can('update', $user);
    }

    public function rules(): array
    {
        $user = $this->user();

        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:255'],
            'email' => ['prohibited'],
            'phone' => [
                'sometimes',
                'nullable',
                'string',
                'regex:/^09\d{9}$/',
                Rule::unique('users', 'phone')->ignore($user),
            ],
            'role' => ['prohibited'],
            'status' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'phone_verified_at' => ['prohibited'],
        ];
    }

    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(['name', 'email', 'phone'])) {
                    $validator->errors()->add(
                        'profile',
                        'Provide at least one profile field to update.'
                    );
                }
            },
        ];
    }
}

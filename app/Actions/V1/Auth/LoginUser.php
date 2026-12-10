<?php

namespace App\Actions\V1\Auth;

use App\Enums\UserStatus;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\Hash;

class LoginUser
{
    public function execute(array $credentials): array
    {
        $user = User::where('email', $credentials['email'])->first();

        if (
            ! $user ||
            ! Hash::check($credentials['password'], $user->password)
        ) {
            throw ApiErrorException::forField(ApiErrorCode::INVALID_CREDENTIALS, 'email');
        }

        if ($user->status !== UserStatus::ACTIVE) {
            throw ApiErrorException::forField(ApiErrorCode::ACCOUNT_INACTIVE, 'email');
        }

        $token = $user->createToken(
            'Meetix API Token',
            ['*'],
            now()->addDays(7)
        )->plainTextToken;

        return [
            'user' => $user,
            'token' => $token,
        ];
    }
}

<?php

namespace App\Actions\V1\Auth;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;

class RegisterUser
{
    public function execute(array $attributes): array
    {
        $user = new User;

        $user->name = $attributes['name'];
        $user->email = $attributes['email'];
        $user->password = $attributes['password'];

        $user->role = UserRole::CUSTOMER;
        $user->status = UserStatus::ACTIVE;

        $user->save();
        $user->sendEmailVerificationNotification();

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

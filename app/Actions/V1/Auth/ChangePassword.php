<?php

namespace App\Actions\V1\Auth;

use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ChangePassword
{
    public function execute(User $user, string $currentPassword, string $newPassword): void
    {
        DB::transaction(function () use ($user, $currentPassword, $newPassword): void {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! Hash::check($currentPassword, $lockedUser->password)) {
                throw ApiErrorException::forField(ApiErrorCode::CURRENT_PASSWORD_INVALID, 'current_password');
            }

            $lockedUser->password = $newPassword;
            $lockedUser->save();
            $lockedUser->tokens()->delete();
        });
    }
}

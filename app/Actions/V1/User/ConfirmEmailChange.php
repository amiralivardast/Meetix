<?php

namespace App\Actions\V1\User;

use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class ConfirmEmailChange
{
    /**
     * @return array{old_email: string, new_email: string}
     */
    public function execute(User $user, string $hash): array
    {
        return DB::transaction(function () use ($user, $hash): array {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->getKey());
            $pendingEmail = $lockedUser->pending_email;

            if ($pendingEmail === null || ! hash_equals(sha1($pendingEmail), $hash)) {
                throw new ApiErrorException(ApiErrorCode::EMAIL_CHANGE_LINK_INVALID);
            }

            $emailIsInUse = User::withTrashed()
                ->whereKeyNot($lockedUser->getKey())
                ->where('email', $pendingEmail)
                ->exists();

            if ($emailIsInUse) {
                throw ApiErrorException::forField(ApiErrorCode::EMAIL_NO_LONGER_AVAILABLE, 'email');
            }

            $oldEmail = $lockedUser->email;
            $lockedUser->forceFill([
                'email' => $pendingEmail,
                'pending_email' => null,
                'email_verified_at' => now(),
            ])->save();

            DB::table(config('auth.passwords.'.config('auth.defaults.passwords').'.table'))
                ->whereIn('email', [$oldEmail, $pendingEmail])
                ->delete();

            $lockedUser->tokens()->delete();

            return [
                'old_email' => $oldEmail,
                'new_email' => $pendingEmail,
            ];
        });
    }
}

<?php

namespace App\Actions\V1\User;

use App\Models\User;
use App\Notifications\VerifyPendingEmail;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class RequestEmailChange
{
    public function execute(User $user, string $pendingEmail): void
    {
        $lockedUser = DB::transaction(function () use ($user, $pendingEmail): User {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->getKey());

            if ($lockedUser->email === $pendingEmail) {
                throw ApiErrorException::forField(ApiErrorCode::EMAIL_UNCHANGED, 'email');
            }

            $emailIsInUse = User::withTrashed()
                ->whereKeyNot($lockedUser->getKey())
                ->where(function ($query) use ($pendingEmail): void {
                    $query->where('email', $pendingEmail)
                        ->orWhere('pending_email', $pendingEmail);
                })
                ->exists();

            if ($emailIsInUse) {
                throw ApiErrorException::forField(ApiErrorCode::EMAIL_ALREADY_IN_USE, 'email');
            }

            $lockedUser->pending_email = $pendingEmail;
            $lockedUser->save();

            return $lockedUser;
        });

        $verificationUrl = URL::temporarySignedRoute(
            'api.v1.email-change.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            [
                'user' => $lockedUser->getKey(),
                'hash' => sha1($pendingEmail),
            ]
        );

        Notification::route('mail', $pendingEmail)
            ->notify(new VerifyPendingEmail($verificationUrl));
    }
}

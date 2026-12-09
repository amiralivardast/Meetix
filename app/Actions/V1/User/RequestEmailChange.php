<?php

namespace App\Actions\V1\User;

use App\Models\User;
use App\Notifications\VerifyPendingEmail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;

class RequestEmailChange
{
    public function execute(User $user, string $pendingEmail): void
    {
        $lockedUser = DB::transaction(function () use ($user, $pendingEmail): User {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->getKey());

            if ($lockedUser->email === $pendingEmail) {
                throw ValidationException::withMessages([
                    'email' => ['The new email must be different from your current email.'],
                ]);
            }

            $emailIsInUse = User::withTrashed()
                ->whereKeyNot($lockedUser->getKey())
                ->where(function ($query) use ($pendingEmail): void {
                    $query->where('email', $pendingEmail)
                        ->orWhere('pending_email', $pendingEmail);
                })
                ->exists();

            if ($emailIsInUse) {
                throw ValidationException::withMessages([
                    'email' => ['The email has already been taken.'],
                ]);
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

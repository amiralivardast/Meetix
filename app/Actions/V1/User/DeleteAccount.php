<?php

namespace App\Actions\V1\User;

use App\Models\User;
use App\Notifications\AccountDeleted;
use Exception;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DeleteAccount
{
    /**
     * @return array{notification_queued: bool}
     */
    public function execute(User $user): array
    {
        $account = DB::transaction(function () use ($user): array {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->getKey());

            $email = $lockedUser->email;
            $pendingEmail = $lockedUser->pending_email;
            $avatarPath = $lockedUser->avatar_path;

            $lockedUser->forceFill([
                'name' => 'Deleted account',
                'email' => "deleted-{$lockedUser->getKey()}@accounts.invalid",
                'pending_email' => null,
                'email_verified_at' => null,
                'phone' => null,
                'phone_verified_at' => null,
                'avatar_path' => null,
                'password' => Str::random(64),
                'remember_token' => null,
            ])->save();

            $lockedUser->tokens()->delete();
            $lockedUser->phoneVerificationCodes()->delete();

            DB::table(config('auth.passwords.'.config('auth.defaults.passwords').'.table'))
                ->whereIn('email', array_values(array_filter([$email, $pendingEmail])))
                ->delete();

            $lockedUser->delete();

            return [
                'user_id' => $lockedUser->getKey(),
                'email' => $email,
                'avatar_path' => $avatarPath,
            ];
        });

        if (
            $account['avatar_path'] !== null &&
            ! Storage::disk('public')->delete($account['avatar_path'])
        ) {
            Log::warning('Unable to remove a deleted user profile image.', [
                'user_id' => $account['user_id'],
                'avatar_path' => $account['avatar_path'],
            ]);
        }

        $notificationQueued = true;

        try {
            Notification::route('mail', $account['email'])
                ->notify((new AccountDeleted)->afterCommit());
        } catch (Exception $exception) {
            $notificationQueued = false;

            Log::error('Unable to queue an account deletion notification.', [
                'user_id' => $account['user_id'],
                'exception_class' => $exception::class,
            ]);
        }

        return [
            'notification_queued' => $notificationQueued,
        ];
    }
}

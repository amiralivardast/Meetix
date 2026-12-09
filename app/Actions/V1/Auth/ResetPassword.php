<?php

namespace App\Actions\V1\Auth;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResetPassword
{
    public function execute(string $email, string $token, string $password): string
    {
        $broker = config('auth.defaults.passwords');
        $brokerConfig = config("auth.passwords.{$broker}");
        $connection = DB::connection($brokerConfig['connection'] ?? null);
        $resetUser = null;

        $status = $connection->transaction(function () use (
            $email,
            $token,
            $password,
            $brokerConfig,
            $connection,
            &$resetUser
        ): string {
            return Password::reset([
                'email' => $email,
                'token' => $token,
                'password' => $password,
                'email_verified_at' => static function (Builder $query): void {
                    $query->whereNotNull('email_verified_at');
                },
            ], function (User $user, string $password) use (
                $email,
                $token,
                $brokerConfig,
                $connection,
                &$resetUser
            ): void {
                $resetToken = $connection->table($brokerConfig['table'])
                    ->where('email', $email)
                    ->lockForUpdate()
                    ->first();

                $lockedUser = User::on($connection->getName())
                    ->lockForUpdate()
                    ->findOrFail($user->getKey());

                if (
                    $resetToken === null
                    || $resetToken->created_at === null
                    || ! Hash::check($token, $resetToken->token)
                    || Carbon::parse($resetToken->created_at)
                        ->addSeconds($brokerConfig['expire'] * 60)
                        ->isPast()
                    || ! $lockedUser->hasVerifiedEmail()
                    || $lockedUser->email !== $email
                ) {
                    throw ValidationException::withMessages([
                        'token' => ['This password reset link is invalid or has expired.'],
                    ]);
                }

                $lockedUser->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();
                $lockedUser->tokens()->delete();

                $connection->table($brokerConfig['table'])
                    ->where('email', $email)
                    ->delete();

                $resetUser = $lockedUser;
            });
        });

        if ($status === Password::PASSWORD_RESET && $resetUser instanceof User) {
            event(new PasswordResetEvent($resetUser));
        }

        return $status;
    }
}

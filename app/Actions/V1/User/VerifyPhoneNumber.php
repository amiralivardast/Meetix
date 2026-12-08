<?php

namespace App\Actions\V1\User;

use App\Models\PhoneVerificationCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class VerifyPhoneNumber
{
    public function execute(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $user = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $user->phone || $user->phone_verified_at !== null) {
                return $user->phone_verified_at !== null;
            }

            $verificationCode = PhoneVerificationCode::query()
                ->where('user_id', $user->id)
                ->where('phone', $user->phone)
                ->whereNull('verified_at')
                ->orderByDesc('id')
                ->lockForUpdate()
                ->first();

            if (
                ! $verificationCode ||
                $verificationCode->expires_at->isPast() ||
                $verificationCode->attempts >= 5
            ) {
                return false;
            }

            if (! Hash::check($code, $verificationCode->code_hash)) {
                $verificationCode->increment('attempts');

                return false;
            }

            $verificationCode->update(['verified_at' => now()]);
            $user->phone_verified_at = now();
            $user->save();

            return true;
        }, 3);
    }
}

<?php

namespace App\Actions\V1\User;

use App\Models\PhoneVerificationCode;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class RequestPhoneVerification
{
    public function __construct(
        private readonly SendPhoneVerificationSms $smsSender
    ) {}

    public function execute(User $user): ?string
    {
        if (! $user->phone) {
            throw ApiErrorException::forField(ApiErrorCode::PHONE_REQUIRED, 'phone');
        }

        if ($user->phone_verified_at !== null) {
            throw ApiErrorException::forField(ApiErrorCode::PHONE_ALREADY_VERIFIED, 'phone');
        }

        $apiKey = config('services.sms_ir.api_key');
        $templateId = config('services.sms_ir.template_id');
        $canSendSms = filled($apiKey);
        $canUseDevelopmentCode = ! $canSendSms
            && app()->environment(['local', 'testing']);

        if ($canSendSms && ! filled($templateId)) {
            throw new ServiceUnavailableHttpException(
                null,
                'Phone verification delivery is not configured.'
            );
        }

        if (! $canSendSms && ! $canUseDevelopmentCode) {
            throw new ServiceUnavailableHttpException(
                null,
                'Phone verification delivery is not configured.'
            );
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::transaction(function () use ($user, $code, $canSendSms): void {
            $lockedUser = User::query()
                ->lockForUpdate()
                ->findOrFail($user->id);

            if (! $lockedUser->phone || $lockedUser->phone_verified_at !== null) {
                throw ApiErrorException::forField(ApiErrorCode::PHONE_NOT_VERIFIABLE, 'phone');
            }

            PhoneVerificationCode::query()
                ->where('user_id', $lockedUser->id)
                ->whereNull('verified_at')
                ->delete();

            $lockedUser->phoneVerificationCodes()->create([
                'phone' => $lockedUser->phone,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(10),
            ]);

            if ($canSendSms) {
                $this->smsSender->execute($lockedUser->phone, $code);
            }
        });

        return $canUseDevelopmentCode ? $code : null;
    }
}

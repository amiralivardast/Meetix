<?php

namespace App\Actions\V1\User;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

class SendPhoneVerificationSms
{
    public function execute(string $phone, string $code): void
    {
        try {
            $response = Http::acceptJson()
                ->asJson()
                ->withHeaders([
                    'X-API-KEY' => config('services.sms_ir.api_key'),
                ])
                ->connectTimeout(3)
                ->timeout(8)
                ->post('https://api.sms.ir/v1/send/verify', [
                    'mobile' => $phone,
                    'templateId' => (int) config('services.sms_ir.template_id'),
                    'parameters' => [
                        [
                            'name' => 'Code',
                            'value' => $code,
                        ],
                    ],
                ]);
        } catch (ConnectionException $exception) {
            throw new ServiceUnavailableHttpException(
                null,
                'Phone verification SMS could not be sent.',
                $exception
            );
        }

        if (! $response->successful() || $response->json('status') !== 1) {
            throw new ServiceUnavailableHttpException(
                null,
                'Phone verification SMS could not be sent.'
            );
        }
    }
}

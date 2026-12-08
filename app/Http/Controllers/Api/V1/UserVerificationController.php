<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\User\RequestPhoneVerification;
use App\Actions\V1\User\VerifyPhoneNumber;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\RequestPhoneVerificationRequest;
use App\Http\Requests\Api\V1\User\VerifyPhoneNumberRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class UserVerificationController extends Controller
{
    public function verifyEmail(int $id, string $hash): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        abort_unless(
            hash_equals(sha1($user->getEmailForVerification()), $hash),
            403,
            'This email verification link is invalid.'
        );

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return response()->json([
            'message' => 'Email address verified successfully.',
        ]);
    }

    public function resendEmailVerification(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Email address is already verified.',
            ]);
        }

        $user->sendEmailVerificationNotification();

        return response()->json([
            'message' => 'Email verification link sent.',
        ], 202);
    }

    public function requestPhoneVerification(
        RequestPhoneVerificationRequest $request,
        RequestPhoneVerification $action
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $code = $action->execute($user);
        $response = ['message' => 'Phone verification code sent.'];

        if ($code !== null) {
            $response['verification_code'] = $code;
            $response['message'] = 'Use the development verification code to verify this phone number.';
        }

        return response()->json($response, 202);
    }

    public function verifyPhoneNumber(
        VerifyPhoneNumberRequest $request,
        VerifyPhoneNumber $action
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        if (! $action->execute($user, $request->validated('code'))) {
            throw ValidationException::withMessages([
                'code' => ['The verification code is invalid, expired, or has reached its attempt limit.'],
            ]);
        }

        return response()->json([
            'message' => 'Phone number verified successfully.',
        ]);
    }
}

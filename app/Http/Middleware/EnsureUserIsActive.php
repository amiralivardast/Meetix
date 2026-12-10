<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('sanctum');

        $user = $request->user();
        $status = $user
            ? $user->newQuery()->whereKey($user->getKey())->value('status')
            : null;

        if ($user && $status !== UserStatus::ACTIVE) {
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            throw new ApiErrorException(ApiErrorCode::ACCOUNT_INACTIVE);
        }

        return $next($request);
    }
}

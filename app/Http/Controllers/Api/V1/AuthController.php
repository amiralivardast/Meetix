<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Auth\ChangePassword;
use App\Actions\V1\Auth\LoginUser;
use App\Actions\V1\Auth\LogoutUser;
use App\Actions\V1\Auth\RegisterUser;
use App\Actions\V1\Auth\RequestPasswordResetLink;
use App\Actions\V1\Auth\ResetPassword as ResetPasswordAction;
use App\Actions\V1\User\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Requests\Api\V1\Auth\RequestPasswordResetLinkRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Http\Requests\Api\V1\User\DeleteAccountRequest;
use App\Http\Requests\Api\V1\User\UpdateProfileRequest;
use App\Http\Resources\Api\V1\Auth\AuthResponseResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request,
        RegisterUser $action
    ): JsonResponse {
        $result = $action->execute($request->validated());

        return (new AuthResponseResource([
            'message' => 'Registration successful.',
            'user' => $result['user'],
            'token' => $result['token'],
        ]))->response()->setStatusCode(201);
    }

    public function login(
        LoginRequest $request,
        LoginUser $action
    ): JsonResponse {
        $result = $action->execute($request->validated());

        return (new AuthResponseResource([
            'message' => 'Login successful.',
            'user' => $result['user'],
            'token' => $result['token'],
        ]))->response();
    }

    public function logout(
        Request $request,
        LogoutUser $action
    ): JsonResponse {
        $action->execute($request->user());

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }

    public function me(Request $request): UserResource
    {
        $user = $request->user();

        $this->authorize('viewProfile', $user);

        return new UserResource($user);
    }

    public function updateProfile(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $attributes = $request->validated();
        $phoneChanged = array_key_exists('phone', $attributes)
            && $attributes['phone'] !== $user->phone;

        $user->fill($attributes);

        if ($phoneChanged) {
            $user->phone_verified_at = null;
        }

        $user->save();

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => new UserResource($user),
        ]);
    }

    public function deleteAccount(
        DeleteAccountRequest $request,
        DeleteAccount $action
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $result = $action->execute($user);

        return response()->json([
            'message' => $result['notification_queued']
                ? 'Account deleted successfully. A confirmation email has been queued.'
                : 'Account deleted successfully, but the confirmation email could not be queued.',
            'data' => [
                'account_deleted' => true,
                'notification_queued' => $result['notification_queued'],
            ],
        ]);
    }

    public function changePassword(
        ChangePasswordRequest $request,
        ChangePassword $action
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $action->execute(
            $user,
            $request->validated('current_password'),
            $request->validated('password')
        );

        return response()->json([
            'message' => 'Password updated successfully. Please sign in again.',
        ]);
    }

    public function requestPasswordResetLink(
        RequestPasswordResetLinkRequest $request,
        RequestPasswordResetLink $action
    ): JsonResponse {
        $action->execute($request->validated('email'));

        return response()->json([
            'message' => 'If the email address is eligible for password reset, instructions will be sent.',
        ], 202);
    }

    public function resetPassword(
        ResetPasswordRequest $request,
        ResetPasswordAction $action
    ): JsonResponse {
        $status = $action->execute(
            $request->validated('email'),
            $request->validated('token'),
            $request->validated('password')
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        return response()->json([
            'message' => 'Password has been reset successfully. Please sign in again.',
        ]);
    }
}

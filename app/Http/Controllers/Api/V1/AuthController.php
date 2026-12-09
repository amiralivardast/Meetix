<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Auth\ChangePassword;
use App\Actions\V1\Auth\LoginUser;
use App\Actions\V1\Auth\LogoutUser;
use App\Actions\V1\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ChangePasswordRequest;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Requests\Api\V1\User\UpdateProfileRequest;
use App\Http\Resources\Api\V1\Auth\AuthResponseResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $emailChanged = array_key_exists('email', $attributes)
            && $attributes['email'] !== $user->email;
        $phoneChanged = array_key_exists('phone', $attributes)
            && $attributes['phone'] !== $user->phone;

        $user->fill($attributes);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($phoneChanged) {
            $user->phone_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return response()->json([
            'message' => 'Profile updated successfully.',
            'data' => new UserResource($user),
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
}

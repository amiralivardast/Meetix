<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Auth\LoginUser;
use App\Actions\V1\Auth\LogoutUser;
use App\Actions\V1\Auth\RegisterUser;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\Api\V1\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function register(
        RegisterRequest $request,
        RegisterUser $action
    ): JsonResponse {
        $result = $action->handle($request->validated());

        return response()->json([
            'message' => 'Registration successful.',
            'data' => [
                'user' => new UserResource($result['user']),
                'token' => $result['token'],
            ],
        ], 201);
    }

    public function login(
        LoginRequest $request,
        LoginUser $action
    ): JsonResponse {
        $result = $action->handle($request->validated());

        return response()->json([
            'message' => 'Login successful.',
            'data' => [
                'user' => new UserResource($result['user']),
                'token' => $result['token'],
            ],
        ]);
    }

    public function logout(
        Request $request,
        LogoutUser $action
    ): JsonResponse {
        $action->handle($request->user());

        return response()->json([
            'message' => 'Logout successful.',
        ]);
    }

    public function me(Request $request): UserResource
    {
        $user = $request->user();

        abort_unless(
            $user->status === UserStatus::ACTIVE,
            403,
            'You do not have permission to access this resource.'
        );

        return new UserResource($user);
    }
}

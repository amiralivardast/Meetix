<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Auth\LoginUser;
use App\Actions\V1\Auth\LogoutUser;
use App\Actions\V1\Auth\RegisterUser;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\Api\V1\Auth\AuthResponseResource;
use App\Http\Resources\Api\V1\UserResource;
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
}

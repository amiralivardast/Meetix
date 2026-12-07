<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\User\UpdateUserAccess;
use App\Filters\Api\V1\UserFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\IndexUsersRequest;
use App\Http\Requests\Api\V1\User\UpdateUserRequest;
use App\Http\Resources\Api\V1\AdminUserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class AdminUserController extends Controller
{
    public function index(IndexUsersRequest $request, UserFilter $filter)
    {
        $users = $filter
            ->apply(User::query(), $request->validated())
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return AdminUserResource::collection($users);
    }

    public function show(User $user): AdminUserResource
    {
        $this->authorize('adminView', $user);

        return new AdminUserResource($user);
    }

    public function update(
        UpdateUserRequest $request,
        User $user,
        UpdateUserAccess $action
    ): JsonResponse {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $user = $action->execute(
            $actor,
            $user,
            $request->validated()
        );

        return response()->json([
            'message' => 'User account updated successfully.',
            'data' => new AdminUserResource($user),
        ]);
    }
}

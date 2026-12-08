<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\UpdateAvatarRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class AvatarController extends Controller
{
    public function store(UpdateAvatarRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $avatar = $request->file('avatar');
        $filename = Str::uuid()->toString().'.'.$avatar->extension();
        $path = $avatar->storePubliclyAs(
            'avatars/'.$user->getKey(),
            $filename,
            'public'
        );

        if ($path === false) {
            throw new RuntimeException('The profile image could not be stored.');
        }

        $previousPath = $user->avatar_path;
        $user->avatar_path = $path;
        $user->save();

        $this->deletePreviousAvatar($previousPath, $path, $user);

        return response()->json([
            'message' => 'Profile image updated successfully.',
            'data' => new UserResource($user),
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $previousPath = $user->avatar_path;
        $user->avatar_path = null;
        $user->save();

        $this->deletePreviousAvatar($previousPath, null, $user);

        return response()->json([
            'message' => 'Profile image removed successfully.',
            'data' => new UserResource($user),
        ]);
    }

    private function deletePreviousAvatar(
        ?string $previousPath,
        ?string $currentPath,
        User $user
    ): void {
        if (
            $previousPath !== null &&
            $previousPath !== $currentPath &&
            ! Storage::disk('public')->delete($previousPath)
        ) {
            Log::warning('Unable to remove a replaced profile image.', [
                'user_id' => $user->getKey(),
                'avatar_path' => $previousPath,
            ]);
        }
    }
}

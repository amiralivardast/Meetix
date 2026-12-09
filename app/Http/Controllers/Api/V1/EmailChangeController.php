<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\User\ConfirmEmailChange;
use App\Actions\V1\User\RequestEmailChange;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\User\RequestEmailChangeRequest;
use App\Models\User;
use App\Notifications\EmailChanged;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Notification;

class EmailChangeController extends Controller
{
    public function request(
        RequestEmailChangeRequest $request,
        RequestEmailChange $action
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $action->execute($user, $request->validated('email'));

        return response()->json([
            'message' => 'A confirmation link has been sent to the new email address.',
            'data' => [
                'email' => $user->email,
                'pending_email' => $request->validated('email'),
            ],
        ], 202);
    }

    public function confirm(
        User $user,
        string $hash,
        ConfirmEmailChange $action
    ): JsonResponse {
        $emails = $action->execute($user, $hash);

        Notification::route('mail', $emails['old_email'])
            ->notify(new EmailChanged($emails['new_email']));

        return response()->json([
            'message' => 'Email address changed successfully.',
        ]);
    }
}

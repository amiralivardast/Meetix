<?php

namespace App\Actions\V1\Organizer;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreateOrganizerRequest
{
    public function execute(User $user, array $attributes): OrganizerRequest
    {
        return DB::transaction(function () use ($user, $attributes) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->role !== UserRole::CUSTOMER) {
                throw ValidationException::withMessages([
                    'role' => ['Only customers can request organizer access.'],
                ]);
            }

            if ($user->phone_verified_at === null) {
                throw ValidationException::withMessages([
                    'phone' => ['Verify your phone number before requesting organizer access.'],
                ]);
            }

            $hasPendingRequest = OrganizerRequest::query()
                ->where('user_id', $user->id)
                ->where('status', OrganizerRequestStatus::PENDING)
                ->exists();

            if ($hasPendingRequest) {
                throw ValidationException::withMessages([
                    'request' => ['You already have a pending organizer request.'],
                ]);
            }

            return OrganizerRequest::create([
                'user_id' => $user->id,
                'message' => $attributes['message'],
                'status' => OrganizerRequestStatus::PENDING,
            ]);
        });
    }
}

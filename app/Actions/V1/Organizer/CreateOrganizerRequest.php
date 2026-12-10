<?php

namespace App\Actions\V1\Organizer;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class CreateOrganizerRequest
{
    public function execute(User $user, array $attributes): OrganizerRequest
    {
        return DB::transaction(function () use ($user, $attributes) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($user->role !== UserRole::CUSTOMER) {
                throw ApiErrorException::forField(ApiErrorCode::ORGANIZER_REQUEST_CUSTOMER_ONLY, 'role');
            }

            if ($user->phone_verified_at === null) {
                throw ApiErrorException::forField(ApiErrorCode::ORGANIZER_PHONE_NOT_VERIFIED, 'phone');
            }

            $hasPendingRequest = OrganizerRequest::query()
                ->where('user_id', $user->id)
                ->where('status', OrganizerRequestStatus::PENDING)
                ->exists();

            if ($hasPendingRequest) {
                throw ApiErrorException::forField(ApiErrorCode::ORGANIZER_REQUEST_ALREADY_PENDING, 'request');
            }

            return OrganizerRequest::create([
                'user_id' => $user->id,
                'message' => $attributes['message'],
                'status' => OrganizerRequestStatus::PENDING,
            ]);
        });
    }
}

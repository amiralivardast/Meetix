<?php

namespace App\Actions\V1\Organizer;

use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewOrganizerRequest
{
    public function execute(
        OrganizerRequest $organizerRequest,
        User $admin,
        OrganizerRequestStatus $status,
        ?string $rejectionReason = null
    ): OrganizerRequest {
        return DB::transaction(function () use (
            $organizerRequest,
            $admin,
            $status,
            $rejectionReason
        ) {
            $organizerRequest = OrganizerRequest::query()
                ->lockForUpdate()
                ->findOrFail($organizerRequest->id);

            if ($organizerRequest->status !== OrganizerRequestStatus::PENDING) {
                throw ValidationException::withMessages([
                    'request' => ['This request has already been reviewed.'],
                ]);
            }

            $organizerRequest->status = $status;
            $organizerRequest->reviewed_by = $admin->id;
            $organizerRequest->reviewed_at = now();
            $organizerRequest->rejection_reason = $status === OrganizerRequestStatus::REJECTED
                ? $rejectionReason
                : null;

            $organizerRequest->save();

            if ($status === OrganizerRequestStatus::APPROVED) {
                $organizerRequest->user->role = UserRole::ORGANIZER;
                $organizerRequest->user->save();
            }

            return $organizerRequest->refresh();
        });
    }
}

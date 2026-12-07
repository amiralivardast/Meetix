<?php

namespace App\Actions\V1\Organizer;

use App\Actions\V1\User\UpdateUserAccess;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Models\OrganizerRequest;
use App\Models\User;
use App\Models\UserAccessAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReviewOrganizerRequest
{
    public function __construct(
        private readonly UpdateUserAccess $updateUserAccess
    ) {}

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
            $requestOwner = User::query()
                ->lockForUpdate()
                ->findOrFail($organizerRequest->user_id);

            $organizerRequest = OrganizerRequest::query()
                ->lockForUpdate()
                ->findOrFail($organizerRequest->id);

            if ($organizerRequest->status !== OrganizerRequestStatus::PENDING) {
                throw ValidationException::withMessages([
                    'request' => ['This request has already been reviewed.'],
                ]);
            }

            if ($status === OrganizerRequestStatus::APPROVED) {
                if ($requestOwner->role !== UserRole::CUSTOMER) {
                    throw ValidationException::withMessages([
                        'user' => ['This user is no longer eligible for organizer approval.'],
                    ]);
                }
            }

            $organizerRequest->status = $status;
            $organizerRequest->reviewed_by = $admin->id;
            $organizerRequest->reviewed_at = now();
            $organizerRequest->rejection_reason = $status === OrganizerRequestStatus::REJECTED
                ? $rejectionReason
                : null;

            $organizerRequest->save();

            if ($status === OrganizerRequestStatus::APPROVED) {
                $this->updateUserAccess->execute(
                    $admin,
                    $requestOwner,
                    ['role' => UserRole::ORGANIZER->value],
                    UserAccessAudit::EVENT_ORGANIZER_REQUEST_APPROVED
                );
            }

            return $organizerRequest->refresh();
        });
    }
}

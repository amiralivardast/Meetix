<?php

namespace App\Actions\V1\Organizer;

use App\Enums\OrganizerRequestStatus;
use App\Models\OrganizerRequest;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class CancelOrganizerRequest
{
    public function execute(OrganizerRequest $organizerRequest): OrganizerRequest
    {
        return DB::transaction(function () use ($organizerRequest) {

            $organizerRequest = OrganizerRequest::query()
                ->lockForUpdate()
                ->findOrFail($organizerRequest->id);

            if ($organizerRequest->status !== OrganizerRequestStatus::PENDING) {
                throw ApiErrorException::forField(ApiErrorCode::ORGANIZER_REQUEST_NOT_CANCELLABLE, 'organizer_request');
            }

            // Update fields directly to avoid mass-assignment issues.
            $organizerRequest->status = OrganizerRequestStatus::CANCELLED;
            $organizerRequest->cancelled_at = now();

            $organizerRequest->save();

            return $organizerRequest->refresh();
        });
    }
}

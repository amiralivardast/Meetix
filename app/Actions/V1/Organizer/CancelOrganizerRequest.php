<?php

namespace App\Actions\V1\Organizer;

use App\Enums\OrganizerRequestStatus;
use App\Models\OrganizerRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelOrganizerRequest
{
    public function execute(OrganizerRequest $organizerRequest): OrganizerRequest
    {
        return DB::transaction(function () use ($organizerRequest) {

            $organizerRequest = OrganizerRequest::query()
                ->lockForUpdate()
                ->findOrFail($organizerRequest->id);

            if ($organizerRequest->status !== OrganizerRequestStatus::PENDING) {
                throw ValidationException::withMessages([
                    'organizer_request' => [
                        'Only pending organizer requests can be cancelled.',
                    ],
                ]);
            }

            // Update fields directly to avoid mass-assignment issues.
            $organizerRequest->status = OrganizerRequestStatus::CANCELLED;
            $organizerRequest->cancelled_at = now();

            $organizerRequest->save();

            return $organizerRequest->refresh();
        });
    }
}

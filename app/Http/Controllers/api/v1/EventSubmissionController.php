<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\ReviewEvent;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Event\RejectEventRequest;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use App\Models\EventSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventSubmissionController extends Controller
{
    public function mySubmissions(Request $request): JsonResponse
    {
        $submissions = EventSubmission::query()
            ->with(['event', 'submitter', 'reviewer'])
            ->where('submitted_by', $request->user()->id)
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => EventSubmissionResource::collection($submissions),
            'meta' => [
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'per_page' => $submissions->perPage(),
                'total' => $submissions->total(),
            ],
        ]);
    }

    public function adminIndex(): JsonResponse
    {
        abort_unless(
            request()->user()->role === UserRole::ADMIN,
            403,
            'You are not authorized to view event submissions.'
        );

        $submissions = EventSubmission::query()
            ->with(['event', 'submitter', 'reviewer'])
            ->orderByRaw("
                CASE
                    WHEN status = ? THEN 0
                    ELSE 1
                END
            ", ['pending'])
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => EventSubmissionResource::collection($submissions),
            'meta' => [
                'current_page' => $submissions->currentPage(),
                'last_page' => $submissions->lastPage(),
                'per_page' => $submissions->perPage(),
                'total' => $submissions->total(),
            ],
        ]);
    }

    public function show(string $eventSubmission): EventSubmissionResource
    {
        $user = request()->user();

        // Admin can access every existing submission.
        // If it does not exist, Laravel returns 404.
        if ($user->role === UserRole::ADMIN) {
            $submission = EventSubmission::query()
                ->with(['event', 'submitter', 'reviewer'])
                ->findOrFail($eventSubmission);

            return new EventSubmissionResource($submission);
        }

        // Other roles can only access their own submissions.
        $submission = EventSubmission::query()
            ->with(['event', 'submitter', 'reviewer'])
            ->find($eventSubmission);

        abort_unless(
            $user->role === UserRole::ORGANIZER &&
            $submission &&
            (int) $submission->submitted_by === (int) $user->id,
            403,
            'You are not authorized to view this event submission.'
        );

        return new EventSubmissionResource($submission);
    }

    public function approve(
        string $eventSubmission,
        Request $request,
        ReviewEvent $action
    ): JsonResponse {
        $user = $request->user();

        abort_unless(
            $user->role === UserRole::ADMIN,
            403,
            'You are not authorized to approve event submissions.'
        );

        $submission = EventSubmission::findOrFail($eventSubmission);

        $submission = $action->execute(
            $submission,
            $user,
            true
        );

        return response()->json([
            'message' => 'Event submission approved successfully.',
            'data' => new EventSubmissionResource($submission),
        ]);
    }

    public function reject(
        RejectEventRequest $request,
        string $eventSubmission,
        ReviewEvent $action
    ): JsonResponse {
        $user = $request->user();

        abort_unless(
            $user->role === UserRole::ADMIN,
            403,
            'You are not authorized to reject event submissions.'
        );

        $submission = EventSubmission::findOrFail($eventSubmission);

        $submission = $action->execute(
            $submission,
            $user,
            false,
            $request->validated('rejection_reason')
        );

        return response()->json([
            'message' => 'Event submission rejected successfully.',
            'data' => new EventSubmissionResource($submission),
        ]);
    }
}

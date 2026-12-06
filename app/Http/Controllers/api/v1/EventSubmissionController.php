<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\ReviewEvent;
use App\Enums\EventSubmissionStatus;
use App\Enums\EventSubmissionType;
use App\Enums\UserRole;
use App\Filters\Api\V1\EventSubmissionFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Event\RejectEventRequest;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use App\Models\EventSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventSubmissionController extends Controller
{
    public function mySubmissions(Request $request): JsonResponse
    {
        abort_unless(
            in_array($request->user()->role, [UserRole::ORGANIZER, UserRole::ADMIN], true),
            403,
            'Only organizers and administrators can view their event submissions.'
        );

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

    public function adminIndex(Request $request, EventSubmissionFilter $filter): JsonResponse
    {
        abort_unless(
            $request->user()->role === UserRole::ADMIN,
            403,
            'You are not authorized to view event submissions.'
        );

        $filters = $request->validate([
            'status' => ['sometimes', 'string', Rule::enum(EventSubmissionStatus::class)],
            'type' => ['sometimes', 'string', Rule::enum(EventSubmissionType::class)],
            'search' => ['sometimes', 'string', 'max:255'],
        ]);

        $query = EventSubmission::query()
            ->with(['event', 'submitter', 'reviewer']);

        $submissions = $filter->apply($query, $filters)
            ->orderByRaw('
                CASE
                    WHEN status = ? THEN 0
                    ELSE 1
                END
            ', ['pending'])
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

        // Non-admin users can only discover their own submissions.
        $submission = EventSubmission::query()
            ->with(['event', 'submitter', 'reviewer'])
            ->whereKey($eventSubmission)
            ->where('submitted_by', $user->id)
            ->first();

        abort_if(! $submission, 404, 'Event submission not found.');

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

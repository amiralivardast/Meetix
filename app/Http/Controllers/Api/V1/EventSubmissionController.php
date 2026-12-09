<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\ReviewEvent;
use App\Filters\Api\V1\EventSubmissionFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Event\RejectEventRequest;
use App\Http\Requests\Api\V1\EventSubmission\IndexEventSubmissionsRequest;
use App\Http\Resources\Api\V1\EventSubmission\EventSubmissionCollection;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use App\Models\EventSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventSubmissionController extends Controller
{
    public function mySubmissions(Request $request): EventSubmissionCollection
    {
        $this->authorize('viewOwn', EventSubmission::class);

        $submissions = EventSubmission::query()
            ->with(['event.images', 'submitter', 'reviewer'])
            ->where('submitted_by', $request->user()->id)
            ->latest()
            ->paginate(15);

        return new EventSubmissionCollection($submissions);
    }

    public function adminIndex(IndexEventSubmissionsRequest $request, EventSubmissionFilter $filter): EventSubmissionCollection
    {
        $query = EventSubmission::query()
            ->with(['event.images', 'submitter', 'reviewer']);

        $submissions = $filter->apply($query, $request->validated())
            ->orderByRaw('
                CASE
                    WHEN status = ? THEN 0
                    ELSE 1
                END
            ', ['pending'])
            ->latest()
            ->paginate(15);

        return new EventSubmissionCollection($submissions);
    }

    public function show(string $eventSubmission): EventSubmissionResource
    {
        $user = request()->user();

        // Admin can access every existing submission.
        // If it does not exist, Laravel returns 404.
        if ($user->can('viewAny', EventSubmission::class)) {
            $submission = EventSubmission::query()
                ->with(['event.images', 'submitter', 'reviewer'])
                ->where('ulid', $eventSubmission)
                ->firstOrFail();

            $this->authorize('view', $submission);

            return new EventSubmissionResource($submission);
        }

        // Keep non-admin lookup scoped so foreign records remain indistinguishable from missing ones.
        $submission = EventSubmission::query()
            ->with(['event.images', 'submitter', 'reviewer'])
            ->where('ulid', $eventSubmission)
            ->where('submitted_by', $user->id)
            ->first();

        abort_if(! $submission, 404, 'Event submission not found.');

        $this->authorize('view', $submission);

        return new EventSubmissionResource($submission);
    }

    public function approve(
        string $eventSubmission,
        Request $request,
        ReviewEvent $action
    ): JsonResponse {
        $user = $request->user();

        $this->authorize('approveAny', EventSubmission::class);

        $submission = EventSubmission::where('ulid', $eventSubmission)
            ->firstOrFail();

        $this->authorize('approve', $submission);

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

        $submission = EventSubmission::where('ulid', $eventSubmission)
            ->firstOrFail();

        $this->authorize('reject', $submission);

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

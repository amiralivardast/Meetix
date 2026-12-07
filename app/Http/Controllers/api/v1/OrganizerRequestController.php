<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Organizer\CancelOrganizerRequest;
use App\Actions\V1\Organizer\CreateOrganizerRequest;
use App\Actions\V1\Organizer\ReviewOrganizerRequest;
use App\Enums\OrganizerRequestStatus;
use App\Filters\Api\V1\OrganizerRequestFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organizer\RejectOrganizerRequest as RejectRequest;
use App\Http\Requests\Api\V1\Organizer\StoreOrganizerRequest;
use App\Http\Resources\Api\V1\OrganizerRequestResource;
use App\Http\Resources\Api\V1\OrganizerRequest\OrganizerRequestCollection;
use App\Models\OrganizerRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizerRequestController extends Controller
{
    public function index(Request $request, OrganizerRequestFilter $filter): OrganizerRequestCollection
    {
        $user = $request->user();

        $this->authorize('viewAny', OrganizerRequest::class);

        $query = OrganizerRequest::query()
            ->with(['user', 'reviewer']);

        $filter->apply(
            $query,
            $user->id,
            $user->can('viewAll', OrganizerRequest::class)
        );

        $requests = $query
            ->orderByDesc('created_at')
            ->paginate(15);

        return new OrganizerRequestCollection($requests);
    }

    public function store(
        StoreOrganizerRequest $request,
        CreateOrganizerRequest $action
    ): JsonResponse {
        $organizerRequest = $action->execute(
            $request->user(),
            $request->validated()
        )->load(['user', 'reviewer']);

        return response()->json([
            'message' => 'Organizer request submitted successfully.',
            'data' => new OrganizerRequestResource($organizerRequest),
        ], 201);
    }

    public function show(
        string $organizerRequest,
        Request $request
    ): JsonResponse {
        $user = $request->user();

        // Admin can access all organizer requests.
        if ($user->can('viewAll', OrganizerRequest::class)) {
            $organizerRequest = OrganizerRequest::with(['user', 'reviewer'])
                ->where('ulid', $organizerRequest)
                ->firstOrFail();

            $this->authorize('view', $organizerRequest);

            return new JsonResponse([
                'data' => new OrganizerRequestResource($organizerRequest),
            ]);
        }

        // Customer can only access their own organizer request.
        $organizerRequest = OrganizerRequest::where('ulid', $organizerRequest)
            ->where('user_id', $user->id)
            ->with(['user', 'reviewer'])
            ->first();

        abort_if(
            ! $organizerRequest,
            403,
            'You do not have permission to access this organizer request.'
        );

        $this->authorize('view', $organizerRequest);

        return new JsonResponse([
            'data' => new OrganizerRequestResource($organizerRequest),
        ]);
    }

    public function approve(
        string $organizerRequest,
        Request $request,
        ReviewOrganizerRequest $action
    ): JsonResponse {
        // Check role before searching for the request.
        $this->authorize('approveAny', OrganizerRequest::class);

        $organizerRequest = OrganizerRequest::where('ulid', $organizerRequest)
            ->firstOrFail();

        $this->authorize('review', $organizerRequest);

        $result = $action->execute(
            $organizerRequest,
            $request->user(),
            OrganizerRequestStatus::APPROVED
        )->load(['user', 'reviewer']);

        return response()->json([
            'message' => 'Organizer request approved successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }

    public function reject(
        string $organizerRequest,
        RejectRequest $request,
        ReviewOrganizerRequest $action
    ): JsonResponse {
        $organizerRequest = OrganizerRequest::where('ulid', $organizerRequest)
            ->firstOrFail();

        $this->authorize('review', $organizerRequest);

        $result = $action->execute(
            $organizerRequest,
            $request->user(),
            OrganizerRequestStatus::REJECTED,
            $request->validated('rejection_reason')
        )->load(['user', 'reviewer']);

        return response()->json([
            'message' => 'Organizer request rejected successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }

    public function destroy(
        string $organizerRequest,
        Request $request,
        CancelOrganizerRequest $action
    ): JsonResponse {
        $user = $request->user();

        // Only customers can cancel their own requests.
        $this->authorize('cancelOwn', OrganizerRequest::class);

        // Find only the request owned by the authenticated customer.
        $organizerRequest = OrganizerRequest::query()
            ->where('user_id', $user->id)
            ->where('ulid', $organizerRequest)
            ->first();

        abort_if(
            ! $organizerRequest,
            403,
            'You do not have permission to cancel this organizer request.'
        );

        $this->authorize('delete', $organizerRequest);

        $result = $action->execute($organizerRequest)
            ->load(['user', 'reviewer']);

        return response()->json([
            'message' => 'Organizer request cancelled successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }
}

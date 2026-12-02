<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Organizer\CreateOrganizerRequest;
use App\Actions\V1\Organizer\ReviewOrganizerRequest;
use App\Enums\OrganizerRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organizer\RejectOrganizerRequest as RejectRequest;
use App\Http\Requests\Api\V1\Organizer\StoreOrganizerRequest;
use App\Http\Resources\Api\V1\OrganizerRequestResource;
use App\Models\OrganizerRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizerRequestController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorize('viewAny', OrganizerRequest::class);

        $requests = OrganizerRequest::query()
            ->with(['user', 'reviewer'])
            ->latest()
            ->paginate(15);

        return response()->json([
            'data' => OrganizerRequestResource::collection($requests),
            'meta' => [
                'current_page' => $requests->currentPage(),
                'last_page' => $requests->lastPage(),
                'per_page' => $requests->perPage(),
                'total' => $requests->total(),
            ],
        ]);
    }

    public function store(
        StoreOrganizerRequest $request,
        CreateOrganizerRequest $action
    ): JsonResponse {
        $this->authorize('create', OrganizerRequest::class);

        $organizerRequest = $action->handle(
            $request->user(),
            $request->validated()
        );

        return response()->json([
            'message' => 'Organizer request submitted successfully.',
            'data' => new OrganizerRequestResource($organizerRequest),
        ], 201);
    }

    public function show(OrganizerRequest $organizerRequest): OrganizerRequestResource
    {
        $this->authorize('view', $organizerRequest);

        return new OrganizerRequestResource($organizerRequest);
    }

    public function approve(
        OrganizerRequest $organizerRequest,
        Request $request,
        ReviewOrganizerRequest $action
    ): JsonResponse {
        $this->authorize('review', $organizerRequest);

        $result = $action->handle(
            $organizerRequest,
            $request->user(),
            OrganizerRequestStatus::APPROVED
        );

        return response()->json([
            'message' => 'Organizer request approved successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }

    public function reject(
        OrganizerRequest $organizerRequest,
        RejectRequest $request,
        ReviewOrganizerRequest $action
    ): JsonResponse {
        $this->authorize('review', $organizerRequest);

        $result = $action->handle(
            $organizerRequest,
            $request->user(),
            OrganizerRequestStatus::REJECTED,
            $request->validated('rejection_reason')
        );

        return response()->json([
            'message' => 'Organizer request rejected successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }

    public function destroy(OrganizerRequest $organizerRequest): JsonResponse
    {
        $this->authorize('delete', $organizerRequest);

        $organizerRequest->delete();

        return response()->json([
            'message' => 'Organizer request cancelled successfully.',
        ]);
    }
}

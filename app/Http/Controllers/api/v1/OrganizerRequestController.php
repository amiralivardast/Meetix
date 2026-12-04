<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Organizer\CreateOrganizerRequest;
use App\Actions\V1\Organizer\ReviewOrganizerRequest;
use App\Enums\OrganizerRequestStatus;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Organizer\RejectOrganizerRequest as RejectRequest;
use App\Http\Requests\Api\V1\Organizer\StoreOrganizerRequest;
use App\Http\Resources\Api\V1\OrganizerRequestResource;
use App\Models\OrganizerRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Actions\V1\Organizer\CancelOrganizerRequest;

class OrganizerRequestController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $this->authorize('viewAny', OrganizerRequest::class);

        $query = OrganizerRequest::query()
            ->with(['user', 'reviewer']);

        if ($user->role === UserRole::ADMIN) {
            // Pending requests first, then other statuses.
            $query->orderByRaw("
            CASE
                WHEN status = ? THEN 0
                WHEN status = ? THEN 2
                ELSE 1
            END
        ", [
                OrganizerRequestStatus::PENDING->value,
                OrganizerRequestStatus::CANCELLED->value,
            ]);
        } else {
            // Users can only see their own requests.
            $query->where('user_id', $user->id);
        }

        $requests = $query
            ->orderByDesc('created_at')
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
        $organizerRequest = $action->handle(
            $request->user(),
            $request->validated()
        );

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
        if ($user->role === UserRole::ADMIN) {
            $organizerRequest = OrganizerRequest::with(['user', 'reviewer'])
                ->findOrFail($organizerRequest);

            return new JsonResponse([
                'data' => new OrganizerRequestResource($organizerRequest),
            ]);
        }

        // Customer can only access their own organizer request.
        $organizerRequest = OrganizerRequest::where('id', $organizerRequest)
            ->where('user_id', $user->id)
            ->with(['user', 'reviewer'])
            ->first();

        abort_if(
            !$organizerRequest,
            403,
            'You do not have permission to access this organizer request.'
        );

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
        abort_unless(
            $request->user()->role === UserRole::ADMIN,
            403,
            'You do not have permission to approve organizer requests.'
        );

        $organizerRequest = OrganizerRequest::findOrFail($organizerRequest);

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
        string $organizerRequest,
        RejectRequest $request,
        ReviewOrganizerRequest $action
    ): JsonResponse {
        // Check role before searching for the request.
        abort_unless(
            $request->user()->role === UserRole::ADMIN,
            403,
            'You do not have permission to reject organizer requests.'
        );

        $organizerRequest = OrganizerRequest::findOrFail($organizerRequest);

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

    public function destroy(
        string $organizerRequest,
        Request $request,
        CancelOrganizerRequest $action
    ): JsonResponse {
        $user = $request->user();

        // Only customers can cancel their own requests.
        abort_unless(
            $user->role === UserRole::CUSTOMER,
            403,
            'Only customers can cancel organizer requests.'
        );

        // Find only the request owned by the authenticated customer.
        $organizerRequest = OrganizerRequest::query()
            ->where('user_id', $user->id)
            ->find($organizerRequest);

        abort_if(
            !$organizerRequest,
            403,
            'You do not have permission to cancel this organizer request.'
        );

        $this->authorize('delete', $organizerRequest);

        $result = $action->handle($organizerRequest);

        return response()->json([
            'message' => 'Organizer request cancelled successfully.',
            'data' => new OrganizerRequestResource($result),
        ]);
    }
}

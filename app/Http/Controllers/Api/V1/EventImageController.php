<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\ManageEventImages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Event\AddEventImagesRequest;
use App\Http\Requests\Api\V1\Event\DeleteEventImageRequest;
use App\Http\Requests\Api\V1\Event\ReorderEventImagesRequest;
use App\Http\Resources\Api\V1\EventImageResource;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use App\Models\Event;
use App\Models\EventImage;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EventImageController extends Controller
{
    public function show(EventImage $eventImage): BinaryFileResponse
    {
        if ($eventImage->event_submission_id === null) {
            throw new ApiErrorException(ApiErrorCode::EVENT_IMAGE_NOT_FOUND);
        }

        $submission = $eventImage->submission;
        if ($submission === null) {
            throw new ApiErrorException(ApiErrorCode::EVENT_IMAGE_NOT_FOUND);
        }
        $this->authorize('view', $submission);

        $path = Storage::disk('local')->path($eventImage->path);
        if (! is_file($path)) {
            throw new ApiErrorException(ApiErrorCode::EVENT_IMAGE_NOT_FOUND);
        }

        return response()->file($path, [
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function store(
        AddEventImagesRequest $request,
        Event $event,
        ManageEventImages $action
    ): JsonResponse {
        $result = $action->append(
            $request->user(),
            $event,
            $request->validated('images')
        );

        if ($result['submission'] !== null) {
            return response()->json([
                'message' => 'Event image changes submitted for review.',
                'data' => new EventSubmissionResource($result['submission']),
            ], 202);
        }

        return response()->json([
            'message' => 'Event images added successfully.',
            'data' => [
                'images' => EventImageResource::collection($result['images']),
            ],
        ]);
    }

    public function destroy(
        DeleteEventImageRequest $request,
        Event $event,
        EventImage $eventImage,
        ManageEventImages $action
    ): JsonResponse {
        $result = $action->remove($request->user(), $event, $eventImage);

        if ($result['submission'] !== null) {
            return response()->json([
                'message' => 'Event image changes submitted for review.',
                'data' => new EventSubmissionResource($result['submission']),
            ], 202);
        }

        return response()->json([
            'message' => 'Event image removed successfully.',
            'data' => [
                'images' => EventImageResource::collection($result['images']),
            ],
        ]);
    }

    public function reorder(
        ReorderEventImagesRequest $request,
        Event $event,
        ManageEventImages $action
    ): JsonResponse {
        $result = $action->reorder(
            $request->user(),
            $event,
            $request->validated('image_ulids')
        );

        if ($result['submission'] !== null) {
            return response()->json([
                'message' => 'Event image changes submitted for review.',
                'data' => new EventSubmissionResource($result['submission']),
            ], 202);
        }

        return response()->json([
            'message' => 'Event images reordered successfully.',
            'data' => [
                'images' => EventImageResource::collection($result['images']),
            ],
        ]);
    }
}

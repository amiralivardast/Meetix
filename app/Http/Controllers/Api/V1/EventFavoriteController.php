<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\AddEventToFavorites;
use App\Actions\V1\Event\RemoveEventFromFavorites;
use App\Enums\EventStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\EventResource;
use App\Models\Event;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Http\Request;

class EventFavoriteController extends Controller
{
    public function index(Request $request)
    {
        $events = $request->user()
            ->favoriteEvents()
            ->with(['category', 'organizer', 'publishedImages'])
            ->where('events.status', EventStatus::PUBLISHED->value)
            ->whereHas('ticketTypes', fn ($query) => $query->where('is_active', true))
            ->orderByPivot('created_at', 'desc')
            ->orderBy('events.id', 'desc')
            ->paginate(15)
            ->withQueryString();

        return EventResource::collection($events);
    }

    public function store(
        string $event,
        Request $request,
        AddEventToFavorites $action
    ) {
        $event = Event::query()
            ->where('slug', $event)
            ->where('status', EventStatus::PUBLISHED->value)
            ->whereHas('ticketTypes', fn ($query) => $query->where('is_active', true))
            ->first();

        if (! $event) {
            throw new ApiErrorException(ApiErrorCode::EVENT_NOT_FOUND);
        }

        $this->authorize('favorite', $event);

        $added = $action->execute($request->user(), $event);
        $event->load(['category', 'organizer', 'publishedImages']);

        return response()->json([
            'message' => $added
                ? 'Event added to favorites.'
                : 'Event is already in favorites.',
            'data' => new EventResource($event),
        ], $added ? 201 : 200);
    }

    public function destroy(
        string $event,
        Request $request,
        RemoveEventFromFavorites $action
    ) {
        $event = $request->user()
            ->favoriteEvents()
            ->where('events.slug', $event)
            ->first();

        abort_if(! $event, 404, 'Favorite event not found.');

        $action->execute($request->user(), $event);

        return response()->json([
            'message' => 'Event removed from favorites.',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Event\CreateEvent;
use App\Actions\V1\Event\DeleteEvent;
use App\Actions\V1\Event\ReviewEvent;
use App\Actions\V1\Event\UpdateEvent;
use App\Enums\EventStatus;
use App\Enums\EventSubmissionStatus;
use App\Enums\UserRole;
use App\Filters\Api\V1\EventFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Event\RejectEventRequest;
use App\Http\Requests\Api\V1\Event\ReplaceEventRequest;
use App\Http\Requests\Api\V1\Event\StoreEventRequest;
use App\Http\Requests\Api\V1\Event\UpdateEventRequest;
use App\Http\Resources\Api\V1\EventResource;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use App\Models\Event;
use App\Models\EventSubmission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EventController extends Controller
{
    public function index(Request $request, EventFilter $filter)
    {
        Auth::shouldUse('sanctum');

        $this->authorize('viewAny', Event::class);

        $query = Event::query()
            ->with(['category', 'organizer'])
            ->where('status', EventStatus::PUBLISHED->value)
            ->whereHas('ticketTypes', function ($query) {
                $query->where('is_active', true);
            });

        $events = $filter
            ->apply($query, $request->query())
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return EventResource::collection($events);
    }

    public function store(StoreEventRequest $request, CreateEvent $action)
    {
        $event = $action->execute(
            $request->validated(),
            $request->user()
        );

        $event->load(['category', 'organizer', 'ticketTypes']);

        if ($request->user()->role === UserRole::ADMIN) {
            return (new EventResource($event))
                ->response()
                ->setStatusCode(201);
        }

        $submission = $event->submissions()
            ->where('status', EventSubmissionStatus::PENDING)
            ->latest()
            ->first();

        return response()->json([
            'data' => new EventResource($event),
            'submission' => new EventSubmissionResource($submission),
        ], 201);
    }

    public function show(string $event, Request $request)
    {
        Auth::shouldUse('sanctum');

        $event = Event::find($event);

        abort_if(! $event, 404, 'Event not found.');

        $user = $request->user();

        $canManage = $user && (
            $user->role === UserRole::ADMIN ||
            (
                $user->role === UserRole::ORGANIZER &&
                $event->organizer_id === $user->id
            )
        );

        $ticketTypes = $event->ticketTypes();

        if (! $canManage) {

            abort_if(
                $event->status !== EventStatus::PUBLISHED,
                404,
                'Event not found.'
            );

            // Public users can see active ticket types,
            // even if their capacity is fully reserved.
            $ticketTypes->where('is_active', true);

            // Hide events without any active ticket type.
            abort_unless(
                $ticketTypes->exists(),
                404,
                'Event not found.'
            );
        }

        $event->setRelation(
            'ticketTypes',
            $ticketTypes->get()
        );

        $event->loadMissing(['category', 'organizer']);

        $this->authorize('view', $event);

        return new EventResource($event);
    }

    public function replace(
        ReplaceEventRequest $request,
        Event $event,
        UpdateEvent $action
    ) {
        return $this->updateEventResponse(
            $action->execute(
                $request->user(),
                $event,
                $request->validated()
            )
        );
    }

    public function update(
        UpdateEventRequest $request,
        Event $event,
        UpdateEvent $action
    ) {
        return $this->updateEventResponse(
            $action->execute(
                $request->user(),
                $event,
                $request->validated()
            )
        );
    }

    private function updateEventResponse(Event|EventSubmission $result)
    {
        if ($result instanceof EventSubmission) {
            $result->load(['event', 'submitter', 'reviewer']);

            return response()->json([
                'message' => 'Event changes submitted for review.',
                'data' => new EventSubmissionResource($result),
            ]);
        }

        $result->load(['category', 'organizer', 'ticketTypes']);

        return new EventResource($result);
    }

    public function destroy(
        Event $event,
        DeleteEvent $action
    ) {
        $this->authorize('delete', $event);

        $action->execute($event);

        return response()->json([
            'message' => 'Event cancelled successfully.',
        ]);
    }

    public function approve(
        Request $request,
        string $event,
        ReviewEvent $action
    ) {
        abort_unless(
            $request->user()->role === UserRole::ADMIN,
            403,
            'You are not authorized to approve events.'
        );

        $event = Event::findOrFail($event);

        $this->authorize('approve', $event);

        $event = $action->execute(
            $event,
            $request->user(),
            true
        );

        return new EventResource($event);
    }

    public function reject(
        RejectEventRequest $request,
        string $event,
        ReviewEvent $action
    ) {
        abort_unless(
            $request->user()->role === UserRole::ADMIN,
            403,
            'You are not authorized to reject events.'
        );

        $event = Event::findOrFail($event);

        $this->authorize('reject', $event);

        $event = $action->execute(
            $event,
            $request->user(),
            false,
            $request->validated('rejection_reason')
        );

        return new EventResource($event);
    }

    public function myEvents(Request $request, EventFilter $filter)
    {
        $this->authorize('viewOwn', Event::class);

        $user = $request->user();

        $query = Event::query()
            ->with(['category', 'organizer'])
            ->where('organizer_id', $user->id);

        $events = $filter
            ->apply($query, $request->query())
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return EventResource::collection($events);
    }

    public function adminIndex(Request $request, EventFilter $filter)
    {
        $this->authorize('manageAny', Event::class);

        $query = Event::query()
            ->with([
                'category',
                'organizer',
                'ticketTypes',
                'pendingSubmission.submitter',
            ])
            ->orderByRaw("
                CASE status
                    WHEN 'pending' THEN 1
                    ELSE 6
                END
            ")
            ->orderBy('start_at', 'asc');

        $events = $filter
            ->apply($query, $request->query())
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return EventResource::collection($events);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\Event;

use App\Actions\V1\Event\CreateEvent;
use App\Actions\V1\Event\DeleteEvent;
use App\Actions\V1\Event\ReviewEvent;
use App\Actions\V1\Event\UpdateEvent;

use Illuminate\Http\Request;
use App\Http\Requests\Api\V1\Event\RejectEventRequest;
use App\Http\Requests\Api\V1\Event\ReplaceEventRequest;
use App\Http\Requests\Api\V1\Event\StoreEventRequest;
use App\Http\Requests\Api\V1\Event\UpdateEventRequest;
use App\Http\Resources\Api\V1\EventResource;

use App\Enums\UserRole;
use App\Filters\Api\V1\EventFilter;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class EventController extends Controller
{
    public function index(Request $request, EventFilter $filter)
    {
        Auth::shouldUse('sanctum');

        $user = $request->user();

        $query = Event::query()
            ->with(['category', 'organizer']);

        // مهمان و مشتری
        if (!$user || $user->role === UserRole::CUSTOMER) {

            $query->where('status', 'published')
                ->whereHas('ticketTypes', function ($query) {
                    $query->where('is_active', true)
                        ->whereColumn('capacity', '>', 'reserved_quantity');
                });

        }

        // برگزارکننده
        elseif ($user->role === UserRole::ORGANIZER) {

            $query->where(function ($query) use ($user) {

                // تمام رویدادهای خودش
                $query->where('organizer_id', $user->id)

                    // سایر رویدادهای منتشرشده دارای بلیت
                    ->orWhere(function ($query) {
                        $query->where('status', 'published')
                            ->whereHas('ticketTypes', function ($query) {
                                $query->where('is_active', true)
                                    ->whereColumn('capacity', '>', 'reserved_quantity');
                            });
                    });

            });

        }

        // مدیر تمام رویدادها را می‌بیند.

        $events = $filter
            ->apply($query, $request->query())
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return EventResource::collection($events);
    }

    public function store(
        StoreEventRequest $request,
        CreateEvent $action
    ) {
        $event = $action->execute(
            $request->validated(),
            $request->user()
        );

        $event->load(['category', 'organizer']);

        return (new EventResource($event))
            ->response()
            ->setStatusCode(201);
    }

    public function show(Event $event, Request $request)
    {
        Auth::shouldUse('sanctum');

        $this->authorize('view', $event);

        $user = $request->user();

        $canManage = $user && (
            $user->role === UserRole::ADMIN ||
            (
                $user->role === UserRole::ORGANIZER &&
                $event->organizer_id === $user->id
            )
        );

        $ticketTypes = $event->ticketTypes();

        if (!$canManage) {

            $ticketTypes
                ->where('is_active', true)
                ->whereColumn('capacity', '>', 'reserved_quantity');

            // اگر هیچ بلیت فعال و ظرفیت‌داری وجود نداشت،
            // Event برای کاربران عادی نمایش داده نشود.
            if (!$ticketTypes->exists()) {
                abort(404);
            }
        }

        $event->setRelation(
            'ticketTypes',
            $ticketTypes->get()
        );

        $event->loadMissing(['category', 'organizer']);

        return new EventResource($event);
    }

    public function replace(
        ReplaceEventRequest $request,
        Event $event,
        UpdateEvent $action
    ) {
        $updatedEvent = $action->execute(
            $request->user(),
            $event,
            $request->validated()
        );

        $updatedEvent->load(['category', 'organizer']);

        return new EventResource($updatedEvent);
    }

    public function update(
        UpdateEventRequest $request,
        Event $event,
        UpdateEvent $action
    ) {
        $updatedEvent = $action->execute(
            $request->user(),
            $event,
            $request->validated()
        );

        $updatedEvent->load(['category', 'organizer']);

        return new EventResource($updatedEvent);
    }

    public function destroy(
        Event $event,
        DeleteEvent $action
    ) {
        $this->authorize('delete', $event);

        $action->execute($event);

        return response()->json([
            'message' => 'Event deleted successfully.',
        ]);
    }

    public function approve(
        Event $event,
        ReviewEvent $action
    ) {
        $this->authorize('approve', $event);

        $updatedEvent = $action->execute(
            $event,
            request()->user(),
            true
        );

        return new EventResource(
            $updatedEvent->load(['category', 'organizer'])
        );
    }

    public function reject(
        RejectEventRequest $request,
        Event $event,
        ReviewEvent $action
    ) {
        $updatedEvent = $action->execute(
            $event,
            $request->user(),
            false,
            $request->validated('rejection_reason')
        );

        return new EventResource(
            $updatedEvent->load(['category', 'organizer'])
        );
    }
}

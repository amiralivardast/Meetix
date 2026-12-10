<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\TicketType\CreateTicketType;
use App\Actions\V1\TicketType\DeleteTicketType;
use App\Actions\V1\TicketType\UpdateTicketType;
use App\Filters\Api\V1\TicketTypeFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\TicketType\StoreTicketTypeRequest;
use App\Http\Requests\Api\V1\TicketType\UpdateTicketTypeRequest;
use App\Http\Resources\Api\V1\TicketTypeResource;
use App\Models\Event;
use App\Models\TicketType;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class TicketTypeController extends Controller
{
    public function index(Request $request, string $event, TicketTypeFilter $filter)
    {
        Auth::shouldUse('sanctum');

        $event = Event::where('slug', $event)->first();

        if (! $event) {
            throw new ApiErrorException(ApiErrorCode::EVENT_NOT_FOUND);
        }

        if (! Gate::allows('view', $event)) {
            throw new ApiErrorException(ApiErrorCode::EVENT_NOT_FOUND);
        }

        $query = $event->ticketTypes()->getQuery();

        $query = $filter->apply(
            $query,
            $this->canManageEvent($request, $event)
        );

        $ticketTypes = $query
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return TicketTypeResource::collection($ticketTypes);
    }

    public function show(Request $request, string $ticketType)
    {
        Auth::shouldUse('sanctum');

        $ticketType = TicketType::with('event')
            ->where('ulid', $ticketType)
            ->first();

        abort_if(! $ticketType, 404, 'Ticket type not found.');

        abort_unless(
            Gate::allows('view', $ticketType->event),
            404,
            'Ticket type not found.'
        );

        abort_unless(
            Gate::allows('view', $ticketType),
            404,
            'Ticket type not found.'
        );

        return new TicketTypeResource($ticketType);
    }

    public function store(
        StoreTicketTypeRequest $request,
        Event $event,
        CreateTicketType $action
    ) {
        $ticketType = $action->execute(
            $event,
            $request->validated()
        );

        return (new TicketTypeResource($ticketType))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateTicketTypeRequest $request,
        TicketType $ticketType,
        UpdateTicketType $action
    ) {
        $ticketType = $action->execute(
            $ticketType,
            $request->validated()
        );

        return new TicketTypeResource($ticketType);
    }

    public function destroy(
        TicketType $ticketType,
        DeleteTicketType $action
    ) {
        $this->authorize('delete', $ticketType);

        $action->execute($ticketType);

        return response()->json([
            'message' => 'Ticket type deleted successfully.',
        ]);
    }

    private function canManageEvent(
        Request $request,
        Event $event
    ): bool {
        return $request->user()?->can('manageTicketTypes', $event) ?? false;
    }
}

<?php

namespace App\Http\Resources\Api\V1\Event;

use App\Http\Resources\Api\V1\EventResource;
use App\Http\Resources\Api\V1\EventSubmissionResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EventSubmissionCreatedResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        return [
            'data' => EventResource::make($this['event']),
            'submission' => EventSubmissionResource::make($this['submission']),
        ];
    }
}

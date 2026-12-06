<?php

namespace App\Filters\Api\V1;

use App\Enums\OrganizerRequestStatus;
use Illuminate\Database\Eloquent\Builder;

class OrganizerRequestFilter
{
    public function apply(Builder $query, ?int $userId, bool $isAdmin): Builder
    {
        if (! $isAdmin) {
            $query->where('user_id', $userId);
        } else {
            $query->orderByRaw('CASE WHEN status = ? THEN 0 WHEN status = ? THEN 2 ELSE 1 END', [
                OrganizerRequestStatus::PENDING->value,
                OrganizerRequestStatus::CANCELLED->value,
            ]);
        }

        return $query;
    }
}

<?php

namespace App\Filters\Api\V1;

use Illuminate\Database\Eloquent\Builder;

class TicketTypeFilter
{
    public function apply(Builder $query, bool $canManage): Builder
    {
        if (! $canManage) {
            $query->where('is_active', true);
        }

        return $query;
    }
}

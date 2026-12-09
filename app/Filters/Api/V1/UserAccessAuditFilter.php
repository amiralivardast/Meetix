<?php

namespace App\Filters\Api\V1;

use App\Support\JalaliDate;
use Illuminate\Database\Eloquent\Builder;

class UserAccessAuditFilter
{
    public function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                isset($filters['actor_id']),
                fn (Builder $query) => $query->where('actor_id', $filters['actor_id'])
            )
            ->when(
                isset($filters['subject_id']),
                fn (Builder $query) => $query->where('subject_id', $filters['subject_id'])
            )
            ->when(
                isset($filters['event_type']),
                fn (Builder $query) => $query->where('event_type', $filters['event_type'])
            )
            ->when(
                isset($filters['date_from']),
                fn (Builder $query) => $query->whereDate(
                    'created_at',
                    '>=',
                    JalaliDate::toGregorianDate($filters['date_from'])
                )
            )
            ->when(
                isset($filters['date_to']),
                fn (Builder $query) => $query->whereDate(
                    'created_at',
                    '<=',
                    JalaliDate::toGregorianDate($filters['date_to'])
                )
            );
    }
}

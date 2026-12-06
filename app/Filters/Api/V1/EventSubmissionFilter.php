<?php

namespace App\Filters\Api\V1;

use Illuminate\Database\Eloquent\Builder;

class EventSubmissionFilter
{
    public function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status'])
            )
            ->when(
                isset($filters['type']),
                fn (Builder $query) => $query->where('type', $filters['type'])
            )
            ->when(
                isset($filters['search']),
                function (Builder $query) use ($filters) {
                    $search = trim($filters['search']);

                    $query->where(function (Builder $query) use ($search) {
                        if (ctype_digit($search)) {
                            $query->whereKey($search)
                                ->orWhere('event_id', $search);
                        }

                        $query->orWhere('snapshot->title', 'like', "%{$search}%")
                            ->orWhereHas('event', function (Builder $query) use ($search) {
                                $query->where('title', 'like', "%{$search}%")
                                    ->orWhere('slug', 'like', "%{$search}%")
                                    ->orWhere('location', 'like', "%{$search}%");
                            })
                            ->orWhereHas('submitter', function (Builder $query) use ($search) {
                                $query->where('name', 'like', "%{$search}%")
                                    ->orWhere('email', 'like', "%{$search}%");
                            });
                    });
                }
            );
    }
}

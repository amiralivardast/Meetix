<?php

namespace App\Filters\Api\V1;

use Illuminate\Database\Eloquent\Builder;

class EventFilter
{
    public function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                $filters['search'] ?? null,
                function (Builder $query, $search) {
                    $query->where(function (Builder $query) use ($search) {
                        $query->where('title', 'like', "%{$search}%")
                            ->orWhere('description', 'like', "%{$search}%")
                            ->orWhere('location', 'like', "%{$search}%");
                    });
                }
            )
            ->when(
                $filters['category_id'] ?? null,
                fn(Builder $query, $categoryId) =>
                $query->where('category_id', $categoryId)
            )
            ->when(
                $filters['location'] ?? null,
                fn(Builder $query, $location) =>
                $query->where('location', 'like', "%{$location}%")
            )
            ->when(
                $filters['start_from'] ?? null,
                fn(Builder $query, $date) =>
                $query->whereDate('start_at', '>=', $date)
            )
            ->when(
                $filters['start_to'] ?? null,
                fn(Builder $query, $date) =>
                $query->whereDate('start_at', '<=', $date)
            )
            ->when(
                $filters['status'] ?? null,
                fn(Builder $query, $status) =>
                $query->where('status', $status)
            )
            ->when(
                $filters['organizer_id'] ?? null,
                fn(Builder $query, $organizerId) =>
                $query->where('organizer_id', $organizerId)
            );
    }
}

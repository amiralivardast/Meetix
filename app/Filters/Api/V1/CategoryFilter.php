<?php

namespace App\Filters\Api\V1;

use Illuminate\Database\Eloquent\Builder;

class CategoryFilter
{
    public function apply(
        Builder $query,
        array $filters,
        bool $includeInactive = false
    ): Builder {
        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        return $query->when(
            $filters['search'] ?? null,
            function (Builder $query, $search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            }
        );
    }
}

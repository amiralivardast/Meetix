<?php

namespace App\Filters\Api\V1;

use Illuminate\Database\Eloquent\Builder;

class UserFilter
{
    public function apply(Builder $query, array $filters): Builder
    {
        return $query
            ->when(
                isset($filters['search']) && trim($filters['search']) !== '',
                function (Builder $query) use ($filters) {
                    $search = trim($filters['search']);

                    $query->where(function (Builder $query) use ($search) {
                        $query->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");

                        if (ctype_digit($search)) {
                            $query->orWhereKey($search);
                        }
                    });
                }
            )
            ->when(
                isset($filters['role']),
                fn (Builder $query) => $query->where('role', $filters['role'])
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('status', $filters['status'])
            );
    }
}

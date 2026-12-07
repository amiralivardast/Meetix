<?php

namespace App\Actions\V1\Event;

use App\Models\Category;
use Illuminate\Validation\ValidationException;

class EnsureEventCategoryIsActive
{
    public function execute(int $categoryId): Category
    {
        $category = Category::query()
            ->lockForUpdate()
            ->find($categoryId);

        if (! $category || ! $category->is_active) {
            throw ValidationException::withMessages([
                'category_id' => ['The selected category is not active.'],
            ]);
        }

        return $category;
    }
}

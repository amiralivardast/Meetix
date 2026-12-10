<?php

namespace App\Actions\V1\Event;

use App\Models\Category;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;

class EnsureEventCategoryIsActive
{
    public function execute(int $categoryId): Category
    {
        $category = Category::query()
            ->lockForUpdate()
            ->find($categoryId);

        if (! $category || ! $category->is_active) {
            throw ApiErrorException::forField(ApiErrorCode::EVENT_CATEGORY_INACTIVE, 'category_id');
        }

        return $category;
    }
}

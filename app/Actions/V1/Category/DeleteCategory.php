<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class DeleteCategory
{
    public function execute(Category $category): void
    {
        DB::transaction(function () use ($category) {
            $category = Category::query()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if ($category->events()->exists()) {
                throw ApiErrorException::forField(ApiErrorCode::CATEGORY_IN_USE, 'category');
            }

            $category->delete();
        });
    }
}

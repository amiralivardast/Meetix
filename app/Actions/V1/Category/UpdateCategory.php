<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\ApiErrorException;
use Illuminate\Support\Facades\DB;

class UpdateCategory
{
    public function __construct(
        private readonly GenerateUniqueCategorySlug $generateSlug
    ) {}

    public function execute(
        Category $category,
        array $data
    ): Category {
        return DB::transaction(function () use ($category, $data) {
            $category = Category::query()
                ->lockForUpdate()
                ->findOrFail($category->id);

            if (
                isset($data['name'])
                && $data['name'] !== $category->name
            ) {
                $data['slug'] = $this->generateSlug->execute(
                    $data['name'],
                    $category
                );
            }

            if (
                array_key_exists('is_active', $data)
                && ! (bool) $data['is_active']
                && $category->events()->exists()
            ) {
                throw ApiErrorException::forField(ApiErrorCode::CATEGORY_IN_USE, 'is_active');
            }

            $category->update($data);

            return $category->refresh();
        });
    }
}

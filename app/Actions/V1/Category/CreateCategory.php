<?php

namespace App\Actions\V1\Category;

use App\Models\Category;

class CreateCategory
{
    public function __construct(
        private readonly GenerateUniqueCategorySlug $generateSlug
    ) {}

    public function execute(array $data): Category
    {
        return Category::create([
            ...$data,
            'slug' => $this->generateSlug->execute($data['name']),
            'is_active' => $data['is_active'] ?? true,
        ]);
    }
}

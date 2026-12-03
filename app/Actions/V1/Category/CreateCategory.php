<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use Illuminate\Support\Str;

class CreateCategory
{
    public function execute(array $data): Category
    {
        $baseSlug = Str::slug($data['name']) ?: 'category';

        $slug = $baseSlug;
        $counter = 1;

        while (Category::where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . $counter++;
        }

        return Category::create([
            ...$data,
            'slug' => $slug,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }
}

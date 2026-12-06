<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use Illuminate\Support\Str;

class GenerateUniqueCategorySlug
{
    public function execute(string $name, ?Category $except = null): string
    {
        $baseSlug = Str::slug($name) ?: 'category';
        $slug = $baseSlug;
        $counter = 1;

        while (
            Category::query()
                ->where('slug', $slug)
                ->when($except, fn ($query) => $query->where('id', '!=', $except->id))
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$counter++;
        }

        return $slug;
    }
}

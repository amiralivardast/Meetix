<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UpdateCategory
{
    public function execute(
        Category $category,
        array $data
    ): Category {
        if (
            isset($data['name'])
            && $data['name'] !== $category->name
        ) {
            $baseSlug = Str::slug($data['name']) ?: 'category';

            $slug = $baseSlug;
            $counter = 1;

            while (
                Category::where('slug', $slug)
                    ->where('id', '!=', $category->id)
                    ->exists()
            ) {
                $slug = $baseSlug.'-'.$counter++;
            }

            $data['slug'] = $slug;
        }

        if (
            array_key_exists('is_active', $data)
            && ! (bool) $data['is_active']
            && $category->events()->exists()
        ) {
            throw ValidationException::withMessages([
                'is_active' => [
                    'This category cannot be deactivated because it has associated events.',
                ],
            ]);
        }

        $category->update($data);

        return $category->refresh();
    }
}

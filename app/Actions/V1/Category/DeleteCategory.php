<?php

namespace App\Actions\V1\Category;

use App\Models\Category;
use Illuminate\Validation\ValidationException;

class DeleteCategory
{
    public function execute(Category $category): void
    {
        if ($category->events()->exists()) {
            throw ValidationException::withMessages([
                'category' => [
                    'Categories with associated events cannot be deleted.',
                ],
            ]);
        }

        $category->delete();
    }
}

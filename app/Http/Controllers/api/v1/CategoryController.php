<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Category\CreateCategory;
use App\Actions\V1\Category\DeleteCategory;
use App\Actions\V1\Category\UpdateCategory;
use App\Filters\Api\V1\CategoryFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Category\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Category\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Http\Request;
use App\Enums\UserRole;
use Illuminate\Support\Facades\Auth;

class CategoryController extends Controller
{
    public function index(Request $request)
    {
        Auth::shouldUse('sanctum');

        $this->authorize('viewAny', Category::class);

        $query = Category::query();

        if ($request->user()?->role !== UserRole::ADMIN) {
            $query->where('is_active', true);
        }

        $filter = new CategoryFilter();

        $query = $filter->apply(
            $query,
            $request->query()
        );

        $categories = $query
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return CategoryResource::collection($categories);
    }

    public function show(string $category)
    {
        Auth::shouldUse('sanctum');

        $user = Auth::user();

        $query = Category::query();

        if ($user?->role !== UserRole::ADMIN) {
            $query->where('is_active', true);
        }

        $category = $query->findOrFail($category);

        return new CategoryResource($category);
    }

    public function store(
        StoreCategoryRequest $request,
        CreateCategory $action
    ) {
        $category = $action->execute(
            $request->validated()
        );

        return (new CategoryResource($category))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateCategoryRequest $request,
        string $category,
        UpdateCategory $action
    ) {
        $category = Category::findOrFail($category);

        $updatedCategory = $action->execute(
            $category,
            $request->validated()
        );

        return new CategoryResource($updatedCategory);
    }

    public function destroy(
        string $category,
        DeleteCategory $action
    ) {
        // بررسی دسترسی قبل از بررسی وجود کتگوری
        if (request()->user()?->role !== UserRole::ADMIN) {
            abort(403, 'You do not have permission to delete categories.');
        }

        $category = Category::findOrFail($category);

        $action->execute($category);

        return response()->json([
            'message' => 'Category deleted successfully.',
        ]);
    }
}

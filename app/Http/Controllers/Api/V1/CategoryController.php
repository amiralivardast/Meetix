<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\V1\Category\CreateCategory;
use App\Actions\V1\Category\DeleteCategory;
use App\Actions\V1\Category\UpdateCategory;
use App\Filters\Api\V1\CategoryFilter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Category\IndexCategoriesRequest;
use App\Http\Requests\Api\V1\Category\StoreCategoryRequest;
use App\Http\Requests\Api\V1\Category\UpdateCategoryRequest;
use App\Http\Resources\Api\V1\CategoryResource;
use App\Models\Category;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function index(IndexCategoriesRequest $request, CategoryFilter $filter)
    {
        Auth::shouldUse('sanctum');

        $this->authorize('viewAny', Category::class);

        $query = Category::query();
        $canViewInactive = Gate::allows('viewAnyInactive', Category::class);

        $query = $filter->apply(
            $query,
            $request->validated(),
            $canViewInactive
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

        $query = Category::query();

        if (! Gate::allows('viewAnyInactive', Category::class)) {
            $query->where('is_active', true);
        }

        $category = $query
            ->where('slug', $category)
            ->firstOrFail();

        $this->authorize('view', $category);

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
        $category = Category::where('slug', $category)->firstOrFail();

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
        // بررسی دسترسی پیش از بررسی وجود دسته‌بندی
        $this->authorize('deleteAny', Category::class);

        $category = Category::where('slug', $category)->firstOrFail();

        $this->authorize('delete', $category);

        $action->execute($category);

        return response()->json([
            'message' => 'Category deleted successfully.',
        ]);
    }
}

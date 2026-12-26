<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CategoryController extends Controller
{
    /**
     * GET /api/categories
     * Not paginated on purpose: it is a short list the app shows as filter chips.
     */
    public function index(): JsonResponse
    {
        $categories = Category::query()
            ->withCount('books')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(CategoryResource::collection($categories));
    }

    /**
     * POST /api/categories
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:255', 'unique:categories,name'],
            'description' => ['nullable', 'string'],
        ]);

        $category = Category::create($validated);

        return ApiResponse::created(
            new CategoryResource($category),
            'تمت إضافة التصنيف بنجاح.'
        );
    }
}

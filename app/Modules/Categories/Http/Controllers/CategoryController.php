<?php

namespace App\Modules\Categories\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Categories\Http\Requests\StoreCategoryRequest;
use App\Modules\Categories\Http\Requests\UpdateCategoryRequest;
use App\Modules\Categories\Http\Resources\CategoryResource;
use App\Modules\Categories\Services\CategoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryService $categoryService,
    ) {}

    /**
     * List the authenticated user's categories (paginated).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $categories = $this->categoryService->listFor($request->user('api'));

        return CategoryResource::collection($categories);
    }

    /**
     * Store a new category for the authenticated user.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->createFor(
            $request->user('api'),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Categoria criada com sucesso.',
            'data' => CategoryResource::make($category),
        ], 201);
    }

    /**
     * Show a single category owned by the authenticated user.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $category = $this->categoryService->findFor($request->user('api'), $id);

        return response()->json([
            'data' => CategoryResource::make($category),
        ]);
    }

    /**
     * Update a category owned by the authenticated user.
     */
    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        $category = $this->categoryService->findFor($request->user('api'), $id);

        $category = $this->categoryService->update($category, $request->validated());

        return response()->json([
            'message' => 'Categoria atualizada com sucesso.',
            'data' => CategoryResource::make($category),
        ]);
    }

    /**
     * Delete a category owned by the authenticated user.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $category = $this->categoryService->findFor($request->user('api'), $id);

        $this->categoryService->delete($category);

        return response()->json([
            'message' => 'Categoria eliminada com sucesso.',
        ]);
    }
}

<?php

namespace App\Modules\Categories\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Categories\Http\Requests\AttachCategoryRequest;
use App\Modules\Categories\Http\Resources\CategoryResource;
use App\Modules\Categories\Services\CategoryService;
use App\Modules\Categories\Services\ContactCategoryService;
use App\Modules\Contacts\Http\Resources\ContactResource;
use App\Modules\Contacts\Services\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactCategoryController extends Controller
{
    public function __construct(
        private readonly ContactCategoryService $contactCategoryService,
        private readonly ContactService $contactService,
        private readonly CategoryService $categoryService,
    ) {}

    /**
     * List the categories of a contact owned by the authenticated user.
     */
    public function indexForContact(Request $request, int $id): AnonymousResourceCollection
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        return CategoryResource::collection($this->contactCategoryService->listForContact($contact));
    }

    /**
     * Associate a category with a contact owned by the authenticated user.
     */
    public function attach(AttachCategoryRequest $request, int $id): JsonResponse
    {
        $user = $request->user('api');

        $contact = $this->contactService->findFor($user, $id);
        $category = $this->categoryService->findFor($user, (int) $request->validated('category_id'));

        $this->contactCategoryService->attach($contact, $category);

        return response()->json([
            'message' => 'Categoria associada ao contacto com sucesso.',
            'data' => CategoryResource::make($category),
        ], 201);
    }

    /**
     * Remove the association between a contact and a category.
     */
    public function detach(Request $request, int $id, int $categoryId): JsonResponse
    {
        $user = $request->user('api');

        $contact = $this->contactService->findFor($user, $id);
        $category = $this->categoryService->findFor($user, $categoryId);

        $this->contactCategoryService->detach($contact, $category);

        return response()->json([
            'message' => 'Categoria removida do contacto com sucesso.',
        ]);
    }

    /**
     * List the contacts that belong to a category owned by the authenticated user.
     */
    public function indexContacts(Request $request, int $id): AnonymousResourceCollection
    {
        $category = $this->categoryService->findFor($request->user('api'), $id);

        return ContactResource::collection($this->contactCategoryService->listContactsForCategory($category));
    }
}

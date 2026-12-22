<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Http\Requests\IndexContactRequest;
use App\Modules\Contacts\Http\Requests\StoreContactRequest;
use App\Modules\Contacts\Http\Requests\UpdateContactRequest;
use App\Modules\Contacts\Http\Resources\ContactResource;
use App\Modules\Contacts\Services\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ContactController extends Controller
{
    public function __construct(
        private readonly ContactService $contactService,
    ) {}

    /**
     * List the authenticated user's contacts (search, filters, sorting and pagination).
     */
    public function index(IndexContactRequest $request): AnonymousResourceCollection
    {
        $contacts = $this->contactService->listFor(
            $request->user('api'),
            $request->validated(),
        );

        return ContactResource::collection($contacts);
    }

    /**
     * List the authenticated user's favourite contacts.
     */
    public function favorites(IndexContactRequest $request): AnonymousResourceCollection
    {
        $contacts = $this->contactService->favoritesFor(
            $request->user('api'),
            $request->validated(),
        );

        return ContactResource::collection($contacts);
    }

    /**
     * Store a new contact for the authenticated user.
     */
    public function store(StoreContactRequest $request): JsonResponse
    {
        $contact = $this->contactService->createFor(
            $request->user('api'),
            $request->validated(),
        );

        return response()->json([
            'message' => 'Contacto criado com sucesso.',
            'data' => ContactResource::make($contact),
        ], 201);
    }

    /**
     * List the authenticated user's soft-deleted contacts (trash).
     */
    public function trash(IndexContactRequest $request): AnonymousResourceCollection
    {
        $contacts = $this->contactService->trashFor(
            $request->user('api'),
            $request->validated(),
        );

        return ContactResource::collection($contacts);
    }

    /**
     * Restore a soft-deleted contact owned by the authenticated user.
     */
    public function restore(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findTrashedFor($request->user('api'), $id);

        $contact = $this->contactService->restore($contact);

        return response()->json([
            'message' => 'Contacto restaurado com sucesso.',
            'data' => ContactResource::make($contact),
        ]);
    }

    /**
     * Show a single contact owned by the authenticated user.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        return response()->json([
            'data' => ContactResource::make($contact),
        ]);
    }

    /**
     * Update a contact owned by the authenticated user.
     */
    public function update(UpdateContactRequest $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        $contact = $this->contactService->update($contact, $request->validated());

        return response()->json([
            'message' => 'Contacto atualizado com sucesso.',
            'data' => ContactResource::make($contact),
        ]);
    }

    /**
     * Mark a contact owned by the authenticated user as favourite.
     */
    public function favorite(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        $contact = $this->contactService->setFavorite($contact, true);

        return response()->json([
            'message' => 'Contacto adicionado aos favoritos.',
            'is_favorite' => $contact->is_favorite,
        ]);
    }

    /**
     * Remove a contact owned by the authenticated user from the favourites.
     */
    public function unfavorite(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        $contact = $this->contactService->setFavorite($contact, false);

        return response()->json([
            'message' => 'Contacto removido dos favoritos.',
            'is_favorite' => $contact->is_favorite,
        ]);
    }

    /**
     * Permanently delete a soft-deleted contact owned by the authenticated user.
     */
    public function forceDelete(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findTrashedFor($request->user('api'), $id);

        $this->contactService->forceDelete($contact);

        return response()->json([
            'message' => 'Contacto eliminado definitivamente com sucesso.',
        ]);
    }

    /**
     * Delete a contact owned by the authenticated user (soft delete).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $id);

        $this->contactService->delete($contact);

        return response()->json([
            'message' => 'Contacto eliminado com sucesso.',
        ]);
    }
}

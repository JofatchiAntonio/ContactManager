<?php

namespace App\Modules\Contacts\Http\Controllers;

use App\Http\Controllers\Controller;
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
     * List the authenticated user's contacts (paginated).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $contacts = $this->contactService->listFor($request->user('api'));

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
     * Delete a contact owned by the authenticated user.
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

<?php

namespace App\Modules\Phones\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Contacts\Services\ContactService;
use App\Modules\Phones\Http\Requests\StorePhoneRequest;
use App\Modules\Phones\Http\Requests\UpdatePhoneRequest;
use App\Modules\Phones\Http\Resources\PhoneResource;
use App\Modules\Phones\Services\PhoneService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PhoneController extends Controller
{
    public function __construct(
        private readonly PhoneService $phoneService,
        private readonly ContactService $contactService,
    ) {}

    /**
     * List the phone numbers of a contact owned by the authenticated user.
     */
    public function index(Request $request, int $contactId): AnonymousResourceCollection
    {
        $contact = $this->contactService->findFor($request->user('api'), $contactId);

        return PhoneResource::collection($this->phoneService->listForContact($contact));
    }

    /**
     * Add a phone number to a contact owned by the authenticated user.
     */
    public function store(StorePhoneRequest $request, int $contactId): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $contactId);

        $phone = $this->phoneService->createForContact($contact, $request->validated());

        return response()->json([
            'message' => 'Telefone adicionado com sucesso.',
            'data' => PhoneResource::make($phone),
        ], 201);
    }

    /**
     * Show a single phone number owned by the authenticated user.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $phone = $this->phoneService->findFor($request->user('api'), $id);

        return response()->json([
            'data' => PhoneResource::make($phone),
        ]);
    }

    /**
     * Update a phone number owned by the authenticated user.
     */
    public function update(UpdatePhoneRequest $request, int $id): JsonResponse
    {
        $phone = $this->phoneService->findFor($request->user('api'), $id);

        $phone = $this->phoneService->update($phone, $request->validated());

        return response()->json([
            'message' => 'Telefone atualizado com sucesso.',
            'data' => PhoneResource::make($phone),
        ]);
    }

    /**
     * Delete a phone number owned by the authenticated user.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $phone = $this->phoneService->findFor($request->user('api'), $id);

        $this->phoneService->delete($phone);

        return response()->json([
            'message' => 'Telefone eliminado com sucesso.',
        ]);
    }
}

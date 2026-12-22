<?php

namespace App\Modules\Addresses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Addresses\Http\Requests\StoreAddressRequest;
use App\Modules\Addresses\Http\Requests\UpdateAddressRequest;
use App\Modules\Addresses\Http\Resources\AddressResource;
use App\Modules\Addresses\Services\AddressService;
use App\Modules\Contacts\Services\ContactService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AddressController extends Controller
{
    public function __construct(
        private readonly AddressService $addressService,
        private readonly ContactService $contactService,
    ) {}

    /**
     * List the addresses of a contact owned by the authenticated user.
     */
    public function index(Request $request, int $contactId): AnonymousResourceCollection
    {
        $contact = $this->contactService->findFor($request->user('api'), $contactId);

        return AddressResource::collection($this->addressService->listForContact($contact));
    }

    /**
     * Add an address to a contact owned by the authenticated user.
     */
    public function store(StoreAddressRequest $request, int $contactId): JsonResponse
    {
        $contact = $this->contactService->findFor($request->user('api'), $contactId);

        $address = $this->addressService->createForContact($contact, $request->validated());

        return response()->json([
            'message' => 'Endereço adicionado com sucesso.',
            'data' => AddressResource::make($address),
        ], 201);
    }

    /**
     * Show a single address owned by the authenticated user.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $address = $this->addressService->findFor($request->user('api'), $id);

        return response()->json([
            'data' => AddressResource::make($address),
        ]);
    }

    /**
     * Update an address owned by the authenticated user.
     */
    public function update(UpdateAddressRequest $request, int $id): JsonResponse
    {
        $address = $this->addressService->findFor($request->user('api'), $id);

        $address = $this->addressService->update($address, $request->validated());

        return response()->json([
            'message' => 'Endereço atualizado com sucesso.',
            'data' => AddressResource::make($address),
        ]);
    }

    /**
     * Delete an address owned by the authenticated user.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $address = $this->addressService->findFor($request->user('api'), $id);

        $this->addressService->delete($address);

        return response()->json([
            'message' => 'Endereço eliminado com sucesso.',
        ]);
    }
}

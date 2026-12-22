<?php

namespace App\Modules\Addresses\Services;

use App\Models\Address;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class AddressService
{
    /**
     * Default type applied when the client does not specify one.
     */
    private const DEFAULT_TYPE = 'other';

    /**
     * List the addresses of the given contact.
     *
     * @return Collection<int, Address>
     */
    public function listForContact(Contact $contact): Collection
    {
        return $contact->addresses()->orderBy('id')->get();
    }

    /**
     * Add an address to the given contact.
     *
     * @param  array{type?: string|null, street: string, city: string, province?: string|null, country?: string|null, postal_code?: string|null}  $data
     */
    public function createForContact(Contact $contact, array $data): Address
    {
        $data['type'] = $data['type'] ?? self::DEFAULT_TYPE;

        return $contact->addresses()->create($data);
    }

    /**
     * Find an address that belongs to one of the user's contacts.
     *
     * @throws ModelNotFoundException
     */
    public function findFor(User $user, int $id): Address
    {
        return Address::query()
            ->whereHas('contact', fn ($query) => $query->where('user_id', $user->id))
            ->findOrFail($id);
    }

    /**
     * Update the given address.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Address $address, array $data): Address
    {
        $address->fill($data)->save();

        return $address->refresh();
    }

    /**
     * Delete the given address.
     */
    public function delete(Address $address): void
    {
        $address->delete();
    }
}

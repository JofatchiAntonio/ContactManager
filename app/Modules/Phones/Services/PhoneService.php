<?php

namespace App\Modules\Phones\Services;

use App\Models\Contact;
use App\Models\Phone;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class PhoneService
{
    /**
     * Default type applied when the client does not specify one.
     */
    private const DEFAULT_TYPE = 'other';

    /**
     * List the phone numbers of the given contact.
     *
     * @return Collection<int, Phone>
     */
    public function listForContact(Contact $contact): Collection
    {
        return $contact->phones()->orderBy('id')->get();
    }

    /**
     * Add a phone number to the given contact.
     *
     * @param  array{phone_number: string, type?: string|null}  $data
     */
    public function createForContact(Contact $contact, array $data): Phone
    {
        $data['type'] = $data['type'] ?? self::DEFAULT_TYPE;

        return $contact->phones()->create($data);
    }

    /**
     * Find a phone number that belongs to one of the user's contacts.
     *
     * @throws ModelNotFoundException
     */
    public function findFor(User $user, int $id): Phone
    {
        return Phone::query()
            ->whereHas('contact', fn ($query) => $query->where('user_id', $user->id))
            ->findOrFail($id);
    }

    /**
     * Update the given phone number.
     *
     * @param  array{phone_number?: string, type?: string}  $data
     */
    public function update(Phone $phone, array $data): Phone
    {
        $phone->fill($data)->save();

        return $phone->refresh();
    }

    /**
     * Delete the given phone number.
     */
    public function delete(Phone $phone): void
    {
        $phone->delete();
    }
}

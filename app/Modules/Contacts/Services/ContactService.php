<?php

namespace App\Modules\Contacts\Services;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ContactService
{
    /**
     * Number of contacts returned per page.
     */
    private const PER_PAGE = 15;

    /**
     * List the contacts owned by the given user.
     */
    public function listFor(User $user): LengthAwarePaginator
    {
        return $user->contacts()
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Create a new contact for the given user.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, company?: string|null, notes?: string|null}  $data
     */
    public function createFor(User $user, array $data): Contact
    {
        return $user->contacts()->create($data);
    }

    /**
     * Find a contact owned by the given user.
     *
     * @throws ModelNotFoundException
     */
    public function findFor(User $user, int $id): Contact
    {
        return $user->contacts()->findOrFail($id);
    }

    /**
     * Update the given contact.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Contact $contact, array $data): Contact
    {
        $contact->fill($data)->save();

        return $contact->refresh();
    }

    /**
     * Delete the given contact.
     */
    public function delete(Contact $contact): void
    {
        $contact->delete();
    }
}

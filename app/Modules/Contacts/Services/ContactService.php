<?php

namespace App\Modules\Contacts\Services;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ContactService
{
    /**
     * Number of contacts returned per page by default.
     */
    private const PER_PAGE = 15;

    /**
     * Maximum number of contacts that can be requested per page.
     */
    private const MAX_PER_PAGE = 100;

    /**
     * Attributes the contact list can be sorted by.
     *
     * @var list<string>
     */
    private const SORTABLE = ['id', 'name', 'email', 'company', 'created_at', 'updated_at'];

    /**
     * List the contacts owned by the given user, applying the provided
     * search, filters, sorting and pagination options.
     *
     * @param  array{search?: string|null, category_id?: int|string|null, company?: string|null, city?: string|null, is_favorite?: string|bool|null, sort_by?: string|null, sort_order?: string|null, per_page?: int|string|null}  $filters
     */
    public function listFor(User $user, array $filters = []): LengthAwarePaginator
    {
        return $this->paginateContacts($user->contacts(), $filters);
    }

    /**
     * List the soft-deleted contacts owned by the given user.
     *
     * @param  array<string, mixed>  $filters
     */
    public function trashFor(User $user, array $filters = []): LengthAwarePaginator
    {
        return $this->paginateContacts($user->contacts()->onlyTrashed(), $filters);
    }

    /**
     * Apply search, filters, sorting and pagination to the given contact query.
     */
    private function paginateContacts($query, array $filters): LengthAwarePaginator
    {
        $this->applySearch($query, $filters['search'] ?? null);
        $this->applyFilters($query, $filters);
        $this->applySorting($query, $filters['sort_by'] ?? null, $filters['sort_order'] ?? null);

        return $query->paginate($this->resolvePerPage($filters['per_page'] ?? null));
    }

    /**
     * Search contacts by name, email, company or phone number.
     */
    private function applySearch($query, ?string $search): void
    {
        if ($search === null || trim($search) === '') {
            return;
        }

        $term = '%'.trim($search).'%';

        $query->where(function ($query) use ($term) {
            $query->where('name', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhere('company', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhereHas('phones', fn ($phones) => $phones->where('phone_number', 'like', $term));
        });
    }

    /**
     * Apply the category, company, city and favourite filters.
     */
    private function applyFilters($query, array $filters): void
    {
        if (! empty($filters['category_id'])) {
            $query->whereHas('categories', fn ($categories) => $categories->where('categories.id', $filters['category_id']));
        }

        if (! empty($filters['company'])) {
            $query->where('company', 'like', '%'.$filters['company'].'%');
        }

        if (! empty($filters['city'])) {
            $query->whereHas('addresses', fn ($addresses) => $addresses->where('city', 'like', '%'.$filters['city'].'%'));
        }

        $isFavorite = $filters['is_favorite'] ?? null;

        if ($isFavorite !== null && $isFavorite !== '') {
            $query->where('is_favorite', filter_var($isFavorite, FILTER_VALIDATE_BOOLEAN));
        }
    }

    /**
     * Apply the requested sorting, defaulting to the most recent contacts.
     */
    private function applySorting($query, ?string $sortBy, ?string $sortOrder): void
    {
        if ($sortBy === null || ! in_array($sortBy, self::SORTABLE, true)) {
            $query->latest('id');

            return;
        }

        $query->orderBy($sortBy, $sortOrder === 'desc' ? 'desc' : 'asc');
    }

    /**
     * Resolve how many contacts should be returned per page.
     */
    private function resolvePerPage(int|string|null $perPage): int
    {
        if ($perPage === null || $perPage === '') {
            return self::PER_PAGE;
        }

        return max(1, min((int) $perPage, self::MAX_PER_PAGE));
    }

    /**
     * List the favourite contacts owned by the given user.
     *
     * @param  array<string, mixed>  $filters
     */
    public function favoritesFor(User $user, array $filters = []): LengthAwarePaginator
    {
        return $this->listFor($user, [...$filters, 'is_favorite' => true]);
    }

    /**
     * Mark or unmark the given contact as favourite.
     */
    public function setFavorite(Contact $contact, bool $isFavorite): Contact
    {
        $contact->is_favorite = $isFavorite;
        $contact->save();

        return $contact->refresh();
    }

    /**
     * Create a new contact for the given user.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null, company?: string|null, notes?: string|null, is_favorite?: bool}  $data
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
     * Find a soft-deleted contact owned by the given user.
     *
     * @throws ModelNotFoundException
     */
    public function findTrashedFor(User $user, int $id): Contact
    {
        return $user->contacts()->onlyTrashed()->findOrFail($id);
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
     * Delete the given contact (soft delete: fills deleted_at).
     */
    public function delete(Contact $contact): void
    {
        $contact->delete();
    }

    /**
     * Restore a soft-deleted contact.
     */
    public function restore(Contact $contact): Contact
    {
        $contact->restore();

        return $contact->refresh();
    }

    /**
     * Permanently delete a soft-deleted contact (cascades to phones,
     * addresses and category associations).
     */
    public function forceDelete(Contact $contact): void
    {
        $contact->forceDelete();
    }
}

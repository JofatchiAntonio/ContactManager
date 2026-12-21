<?php

namespace App\Modules\Categories\Services;

use App\Models\Category;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class ContactCategoryService
{
    /**
     * List the categories of the given contact.
     *
     * @return Collection<int, Category>
     */
    public function listForContact(Contact $contact): Collection
    {
        return $contact->categories()->orderBy('categories.id')->get();
    }

    /**
     * List the contacts that belong to the given category.
     *
     * @return Collection<int, Contact>
     */
    public function listContactsForCategory(Category $category): Collection
    {
        return $category->contacts()->orderBy('contacts.id')->get();
    }

    /**
     * Associate a category with a contact.
     *
     * Attaching an already associated category is a no-op.
     */
    public function attach(Contact $contact, Category $category): void
    {
        $contact->categories()->syncWithoutDetaching([$category->id]);
    }

    /**
     * Remove the association between a contact and a category.
     *
     * @throws ModelNotFoundException
     */
    public function detach(Contact $contact, Category $category): void
    {
        $detached = $contact->categories()->detach($category->id);

        if ($detached === 0) {
            throw (new ModelNotFoundException)->setModel(Category::class, [$category->id]);
        }
    }
}

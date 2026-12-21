<?php

namespace App\Modules\Categories\Services;

use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class CategoryService
{
    /**
     * Number of categories returned per page.
     */
    private const PER_PAGE = 15;

    /**
     * List the categories owned by the given user.
     */
    public function listFor(User $user): LengthAwarePaginator
    {
        return $user->categories()
            ->latest('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * Create a new category for the given user.
     *
     * @param  array{name: string, description?: string|null}  $data
     */
    public function createFor(User $user, array $data): Category
    {
        return $user->categories()->create($data);
    }

    /**
     * Find a category owned by the given user.
     *
     * @throws ModelNotFoundException
     */
    public function findFor(User $user, int $id): Category
    {
        return $user->categories()->findOrFail($id);
    }

    /**
     * Update the given category.
     *
     * @param  array{name?: string, description?: string|null}  $data
     */
    public function update(Category $category, array $data): Category
    {
        $category->fill($data)->save();

        return $category->refresh();
    }

    /**
     * Delete the given category.
     *
     * Contacts stay untouched; only their association with the category is removed.
     */
    public function delete(Category $category): void
    {
        $category->delete();
    }
}

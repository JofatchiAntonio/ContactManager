<?php

use App\Modules\Categories\Http\Controllers\CategoryController;
use App\Modules\Categories\Http\Controllers\ContactCategoryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Categories Module Routes
|--------------------------------------------------------------------------
|
| Categories organize contacts (N:N through category_contact). These routes
| are loaded with the "api" middleware group and the "/api" prefix applied.
|
*/

Route::middleware('auth:api')->group(function () {
    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');

    Route::get('categories/{id}', [CategoryController::class, 'show'])
        ->whereNumber('id')
        ->name('categories.show');

    Route::match(['put', 'patch'], 'categories/{id}', [CategoryController::class, 'update'])
        ->whereNumber('id')
        ->name('categories.update');

    Route::delete('categories/{id}', [CategoryController::class, 'destroy'])
        ->whereNumber('id')
        ->name('categories.destroy');

    // Contact <-> Category associations (N:N).
    Route::get('contacts/{id}/categories', [ContactCategoryController::class, 'indexForContact'])
        ->whereNumber('id')
        ->name('contacts.categories.index');

    Route::post('contacts/{id}/categories', [ContactCategoryController::class, 'attach'])
        ->whereNumber('id')
        ->name('contacts.categories.store');

    Route::delete('contacts/{id}/categories/{categoryId}', [ContactCategoryController::class, 'detach'])
        ->whereNumber(['id', 'categoryId'])
        ->name('contacts.categories.destroy');

    Route::get('categories/{id}/contacts', [ContactCategoryController::class, 'indexContacts'])
        ->whereNumber('id')
        ->name('categories.contacts.index');
});

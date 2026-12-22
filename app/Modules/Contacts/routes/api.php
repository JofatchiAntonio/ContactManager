<?php

use App\Modules\Contacts\Http\Controllers\ContactController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Contacts Module Routes
|--------------------------------------------------------------------------
|
| These routes are loaded automatically by the application bootstrap with
| the "api" middleware group and the "/api" prefix already applied, so
| every endpoint below is available under "/api/contacts".
|
*/

Route::middleware('auth:api')->group(function () {
    Route::get('contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::post('contacts', [ContactController::class, 'store'])->name('contacts.store');

    Route::get('contacts/favorites', [ContactController::class, 'favorites'])->name('contacts.favorites');
    Route::get('contacts/trash', [ContactController::class, 'trash'])->name('contacts.trash');

    Route::patch('contacts/{id}/favorite', [ContactController::class, 'favorite'])
        ->whereNumber('id')
        ->name('contacts.favorite');

    Route::delete('contacts/{id}/favorite', [ContactController::class, 'unfavorite'])
        ->whereNumber('id')
        ->name('contacts.unfavorite');

    Route::patch('contacts/{id}/restore', [ContactController::class, 'restore'])
        ->whereNumber('id')
        ->name('contacts.restore');

    Route::delete('contacts/{id}/force-delete', [ContactController::class, 'forceDelete'])
        ->whereNumber('id')
        ->name('contacts.force-delete');

    Route::get('contacts/{id}', [ContactController::class, 'show'])
        ->whereNumber('id')
        ->name('contacts.show');

    Route::match(['put', 'patch'], 'contacts/{id}', [ContactController::class, 'update'])
        ->whereNumber('id')
        ->name('contacts.update');

    Route::delete('contacts/{id}', [ContactController::class, 'destroy'])
        ->whereNumber('id')
        ->name('contacts.destroy');
});

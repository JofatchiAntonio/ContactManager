<?php

use App\Modules\Addresses\Http\Controllers\AddressController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Addresses Module Routes
|--------------------------------------------------------------------------
|
| Addresses belong to a contact (1:N). These routes are loaded with the
| "api" middleware group and the "/api" prefix already applied.
|
*/

Route::middleware('auth:api')->group(function () {
    Route::get('contacts/{id}/addresses', [AddressController::class, 'index'])
        ->whereNumber('id')
        ->name('contacts.addresses.index');

    Route::post('contacts/{id}/addresses', [AddressController::class, 'store'])
        ->whereNumber('id')
        ->name('contacts.addresses.store');

    Route::get('addresses/{id}', [AddressController::class, 'show'])
        ->whereNumber('id')
        ->name('addresses.show');

    Route::match(['put', 'patch'], 'addresses/{id}', [AddressController::class, 'update'])
        ->whereNumber('id')
        ->name('addresses.update');

    Route::delete('addresses/{id}', [AddressController::class, 'destroy'])
        ->whereNumber('id')
        ->name('addresses.destroy');
});

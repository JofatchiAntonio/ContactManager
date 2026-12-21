<?php

use App\Modules\Phones\Http\Controllers\PhoneController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Phones Module Routes
|--------------------------------------------------------------------------
|
| Phone numbers belong to a contact (1:N). These routes are loaded with the
| "api" middleware group and the "/api" prefix already applied.
|
*/

Route::middleware('auth:api')->group(function () {
    Route::get('contacts/{id}/phones', [PhoneController::class, 'index'])
        ->whereNumber('id')
        ->name('contacts.phones.index');

    Route::post('contacts/{id}/phones', [PhoneController::class, 'store'])
        ->whereNumber('id')
        ->name('contacts.phones.store');

    Route::get('phones/{id}', [PhoneController::class, 'show'])
        ->whereNumber('id')
        ->name('phones.show');

    Route::match(['put', 'patch'], 'phones/{id}', [PhoneController::class, 'update'])
        ->whereNumber('id')
        ->name('phones.update');

    Route::delete('phones/{id}', [PhoneController::class, 'destroy'])
        ->whereNumber('id')
        ->name('phones.destroy');
});

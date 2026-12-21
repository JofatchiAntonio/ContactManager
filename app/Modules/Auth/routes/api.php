<?php

use App\Modules\Auth\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication Module Routes
|--------------------------------------------------------------------------
|
| These routes are loaded automatically by the application bootstrap with
| the "api" middleware group and the "/api" prefix already applied, so
| every endpoint below is available under "/api/...".
|
*/

Route::post('register', [AuthController::class, 'register'])->name('auth.register');
Route::post('login', [AuthController::class, 'login'])->name('auth.login');

Route::middleware('auth:api')->group(function () {
    Route::get('me', [AuthController::class, 'me'])->name('auth.me');
    Route::match(['put', 'patch'], 'me', [AuthController::class, 'updateProfile'])->name('auth.profile.update');
    Route::post('change-password', [AuthController::class, 'changePassword'])->name('auth.change-password');
    Route::post('logout', [AuthController::class, 'logout'])->name('auth.logout');
});

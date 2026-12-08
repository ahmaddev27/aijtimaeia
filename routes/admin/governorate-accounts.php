<?php

use App\Http\Controllers\Admin\GovernorateAccountController;
use Illuminate\Support\Facades\Route;

// The one account of each governorate. `users.manage` opens the screen; UserPolicy decides per account (and keeps
// these accounts off the general users screen). Every route asks to confirm the password again after a remember-me login.
Route::middleware(['auth', 'permission:users.manage', 'remember.confirm', 'throttle:governorate-accounts'])
    ->prefix('admin/governorate-accounts')
    ->name('admin.governorate-accounts.')
    ->group(function () {
        Route::get('/', [GovernorateAccountController::class, 'index'])->name('index');
        Route::post('/', [GovernorateAccountController::class, 'store'])->name('store');
        Route::post('{user}/reset-password', [GovernorateAccountController::class, 'resetPassword'])->whereNumber('user')->name('reset-password');
        Route::post('{user}/reset-two-factor', [GovernorateAccountController::class, 'resetTwoFactor'])->whereNumber('user')->name('reset-two-factor');
        Route::post('{user}/activate', [GovernorateAccountController::class, 'activate'])->whereNumber('user')->name('activate');
        Route::post('{user}/deactivate', [GovernorateAccountController::class, 'deactivate'])->whereNumber('user')->name('deactivate');
    });

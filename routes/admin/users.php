<?php

use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:users.manage', 'remember.confirm'])
    ->prefix('admin/users')
    ->name('admin.users.')
    ->group(function () {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('{user}', [UserController::class, 'show'])->name('show');
        Route::put('{user}', [UserController::class, 'update'])->name('update');
        Route::put('{user}/access', [UserController::class, 'updateAccess'])->name('access.update');
        Route::post('{user}/activate', [UserController::class, 'activate'])->name('activate');
        Route::post('{user}/deactivate', [UserController::class, 'deactivate'])->name('deactivate');
        Route::post('{user}/reset-password', [UserController::class, 'resetPassword'])
            ->middleware('throttle:10,1')->name('reset-password');
        Route::post('{user}/reset-two-factor', [UserController::class, 'resetTwoFactor'])->name('reset-two-factor');
        Route::put('{user}/two-factor-exemption', [UserController::class, 'updateTwoFactorExemption'])
            ->name('two-factor-exemption.update');
    });

<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\Settings\TwoFactorQrCodeController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    Route::put('settings/password', [ProfileController::class, 'updatePassword'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::get('settings/security/qr-code', [TwoFactorQrCodeController::class, 'show'])
        ->middleware('password.confirm')
        ->name('security.qr-code');

    Route::inertia('settings/appearance', 'settings/appearance')->name('appearance.edit');
});

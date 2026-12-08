<?php

use App\Http\Controllers\Admin\LetterSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:settings.manage', 'remember.confirm'])
    ->prefix('admin/letter-settings')
    ->name('admin.letter-settings.')
    ->group(function () {
        Route::get('/', [LetterSettingsController::class, 'edit'])->name('edit');
        Route::put('/', [LetterSettingsController::class, 'update'])->name('update');
        Route::post('header-image', [LetterSettingsController::class, 'storeHeaderImage'])->name('header-image.store');
        Route::delete('header-image', [LetterSettingsController::class, 'destroyHeaderImage'])->name('header-image.destroy');
        Route::post('next-number', [LetterSettingsController::class, 'setNextNumber'])->name('next-number');
    });

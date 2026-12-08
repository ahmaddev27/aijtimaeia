<?php

use App\Http\Controllers\IncomingLetterController;
use App\Http\Controllers\IncomingLetterPdfController;
use Illuminate\Support\Facades\Route;

// The letters the governorates sent to the committee (#255). They hold names and id numbers, so every page re-confirms
// the password after a remember-me sign-in. Opening a letter records the first opening; printing holds the export slot.
Route::middleware(['auth', 'remember.confirm', 'throttle:incoming-letters'])->prefix('incoming-letters')->name('incoming-letters.')->group(function () {
    Route::middleware('permission:governorate_letters.view')->group(function () {
        Route::get('/', [IncomingLetterController::class, 'index'])->name('index');
        Route::get('{letter}', [IncomingLetterController::class, 'show'])->whereNumber('letter')->name('show');
        Route::get('{letter}/requests/{memberRequest}', [IncomingLetterController::class, 'memberRequest'])
            ->whereNumber(['letter', 'memberRequest'])->name('requests.show');
    });

    Route::get('{letter}/pdf', IncomingLetterPdfController::class)
        ->middleware('permission:governorate_letters.print')->whereNumber('letter')->name('pdf');
});

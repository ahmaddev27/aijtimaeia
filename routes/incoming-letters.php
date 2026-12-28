<?php

use App\Http\Controllers\IncomingLetterController;
use App\Http\Controllers\IncomingLetterFileController;
use Illuminate\Support\Facades\Route;

// The letters the governorates sent to the committee (#255). They hold names and id numbers. Opening a letter records
// the first opening; printing holds the export slot.
Route::middleware(['auth', 'throttle:incoming-letters'])->prefix('incoming-letters')->name('incoming-letters.')->group(function () {
    Route::middleware('permission:governorate_letters.view')->group(function () {
        Route::get('/', [IncomingLetterController::class, 'index'])->name('index');
        Route::get('{letter}', [IncomingLetterController::class, 'show'])->whereNumber('letter')->name('show');
        Route::get('{letter}/requests/{memberRequest}', [IncomingLetterController::class, 'memberRequest'])
            ->whereNumber(['letter', 'memberRequest'])->name('requests.show');
    });

    Route::middleware('permission:governorate_letters.print')->group(function () {
        Route::get('{letter}/pdf', [IncomingLetterFileController::class, 'pdf'])->whereNumber('letter')->name('pdf');
        Route::get('{letter}/word', [IncomingLetterFileController::class, 'word'])->whereNumber('letter')->name('word');
    });
});

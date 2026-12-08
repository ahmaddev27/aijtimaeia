<?php

use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\CorrespondencePdfController;
use Illuminate\Support\Facades\Route;

// A correspondence is a letter that asks to disburse one study or a group of studies (#247). The list and the
// reprint need `correspondences.view`; making a new one needs `correspondences.create`. Every route carries
// remember.confirm: the screens list names and ids, and the PDF carries them.
Route::middleware(['auth', 'permission:correspondences.view', 'remember.confirm'])->group(function () {
    Route::get('correspondences', [CorrespondenceController::class, 'index'])->middleware('throttle:search')->name('correspondences.index');
});

// Registered before any {correspondence} route so "create" is never read as an id.
Route::middleware(['auth', 'permission:correspondences.create', 'remember.confirm'])->group(function () {
    Route::get('correspondences/create', [CorrespondenceController::class, 'create'])->middleware('throttle:search')->name('correspondences.create');
    Route::post('correspondences', [CorrespondenceController::class, 'store'])->middleware('throttle:letter')->name('correspondences.store');
});

Route::middleware(['auth', 'permission:correspondences.view', 'remember.confirm', 'throttle:letter'])->group(function () {
    Route::get('correspondences/{correspondence}/pdf', CorrespondencePdfController::class)->whereNumber('correspondence')->name('correspondences.pdf');
});

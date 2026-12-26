<?php

use App\Http\Controllers\CorrespondenceController;
use App\Http\Controllers\CorrespondencePdfController;
use Illuminate\Support\Facades\Route;

// A correspondence is a letter that asks to disburse one study or a group of studies (#247). The list and the
// reprint need `correspondences.view`; making a new one and editing its text before printing need `correspondences.create`.
Route::middleware(['auth', 'permission:correspondences.view'])->group(function () {
    Route::get('correspondences', [CorrespondenceController::class, 'index'])->middleware('throttle:search')->name('correspondences.index');
});

// Registered before any {correspondence} route so "create" is never read as an id.
Route::middleware(['auth', 'permission:correspondences.create'])->group(function () {
    Route::get('correspondences/create', [CorrespondenceController::class, 'create'])->middleware('throttle:search')->name('correspondences.create');
    Route::post('correspondences', [CorrespondenceController::class, 'store'])->middleware('throttle:letter')->name('correspondences.store');
    Route::get('correspondences/{correspondence}/edit', [CorrespondenceController::class, 'edit'])->middleware('throttle:details')->whereNumber('correspondence')->name('correspondences.edit');
    Route::put('correspondences/{correspondence}', [CorrespondenceController::class, 'update'])->middleware('throttle:letter')->whereNumber('correspondence')->name('correspondences.update');
});

Route::middleware(['auth', 'permission:correspondences.view', 'throttle:letter'])->group(function () {
    Route::get('correspondences/{correspondence}/pdf', CorrespondencePdfController::class)->whereNumber('correspondence')->name('correspondences.pdf');
});

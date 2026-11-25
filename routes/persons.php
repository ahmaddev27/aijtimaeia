<?php

use App\Http\Controllers\PersonColumnController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:persons.view', 'throttle:search'])->group(function () {
    Route::get('persons', [PersonController::class, 'index'])->name('persons.index');
});

// A display preference: it costs no search, so it stays out of the search limiter.
Route::middleware(['auth', 'permission:persons.view'])->group(function () {
    Route::put('persons/columns', [PersonColumnController::class, 'update'])->name('persons.columns.update');
});

Route::middleware(['auth', 'permission:persons.view', 'throttle:details'])->group(function () {
    Route::get('persons/{person}', [PersonController::class, 'show'])->whereNumber('person')->name('persons.show');
});

Route::middleware(['auth', 'permission:persons.export', 'throttle:export'])->group(function () {
    Route::get('persons/export', PersonExportController::class)->name('persons.export');
});

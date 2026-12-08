<?php

use App\Http\Controllers\PersonColumnController;
use App\Http\Controllers\PersonController;
use App\Http\Controllers\PersonExportController;
use App\Http\Controllers\PersonRoleController;
use App\Http\Controllers\PersonWriteController;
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

Route::middleware(['auth', 'permission:persons.export', 'remember.confirm', 'throttle:export'])->group(function () {
    Route::get('persons/export', PersonExportController::class)->name('persons.export');
});

Route::middleware(['auth', 'permission:persons.create'])->group(function () {
    Route::get('persons/create', [PersonWriteController::class, 'create'])->name('persons.create');
    Route::post('persons', [PersonWriteController::class, 'store'])->name('persons.store');
});

Route::middleware(['auth', 'permission:persons.update'])->group(function () {
    Route::get('persons/{person}/edit', [PersonWriteController::class, 'edit'])->middleware('throttle:details')->whereNumber('person')->name('persons.edit');
    Route::put('persons/{person}', [PersonWriteController::class, 'update'])->whereNumber('person')->name('persons.update');
    Route::post('persons/{person}/roles', [PersonRoleController::class, 'store'])->middleware('throttle:details')->whereNumber('person')->name('persons.roles.store');
    Route::delete('persons/{person}/roles/{role}', [PersonRoleController::class, 'destroy'])->middleware('throttle:details')->whereNumber(['person', 'role'])->name('persons.roles.destroy');
});

Route::middleware(['auth', 'permission:persons.delete'])->group(function () {
    Route::delete('persons/{person}', [PersonWriteController::class, 'destroy'])->whereNumber('person')->name('persons.destroy');
    Route::post('persons/{person}/restore', [PersonWriteController::class, 'restore'])->whereNumber('person')->name('persons.restore');
});

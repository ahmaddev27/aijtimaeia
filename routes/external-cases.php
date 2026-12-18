<?php

use App\Http\Controllers\ExternalCaseBatchController;
use App\Http\Controllers\ExternalCaseBatchExcelController;
use App\Http\Controllers\ExternalCaseBatchPdfController;
use App\Http\Controllers\ExternalCaseController;
use App\Http\Controllers\ExternalCaseCorrespondenceController;
use App\Http\Controllers\ExternalCaseCreationController;
use App\Http\Controllers\ExternalCaseExportController;
use App\Http\Controllers\ExternalCaseLetterController;
use Illuminate\Support\Facades\Route;

// Every route needs its permission here and the governorate scope in ExternalCasePolicy (checked by the request),
// so a direct URL to another governorate's request is a 403. Ids are numeric so "create" is never read as one.
Route::middleware(['auth', 'permission:external_cases.print', 'throttle:letter'])->group(function () {
    Route::get('external-cases/{externalCase}/letter', ExternalCaseLetterController::class)->whereNumber('externalCase')->name('external-cases.letter');
});

// The case's letter to the committee's recipient: the policy's `view` is checked by the request, like the routes above.
Route::middleware(['auth', 'permission:correspondences.create', 'throttle:letter'])->group(function () {
    Route::post('external-cases/{externalCase}/correspondence', [ExternalCaseCorrespondenceController::class, 'store'])->whereNumber('externalCase')->name('external-cases.correspondence.store');
});

Route::middleware(['auth', 'permission:external_cases.view'])->group(function () {
    Route::get('external-cases', [ExternalCaseController::class, 'index'])->middleware('throttle:search')->name('external-cases.index');
});

Route::middleware(['auth', 'permission:external_cases.create'])->group(function () {
    Route::get('external-cases/create', [ExternalCaseCreationController::class, 'create'])->name('external-cases.create');
    Route::post('external-cases', [ExternalCaseCreationController::class, 'store'])->middleware('throttle:search')->name('external-cases.store');

    // The national id travels in the body, never in the URL, and has its own limiter.
    Route::post('external-cases/lookup-person', [ExternalCaseCreationController::class, 'lookupPerson'])
        ->middleware('throttle:external-case-lookup')->name('external-cases.lookup-person');
});

// Registered before any {externalCase} route so "export" is never read as an id.
Route::middleware(['auth', 'permission:external_cases.export', 'throttle:export'])->group(function () {
    Route::get('external-cases/export', ExternalCaseExportController::class)->name('external-cases.export');
});

Route::middleware(['auth', 'permission:external_cases.view'])->group(function () {
    Route::get('external-cases/{externalCase}', [ExternalCaseController::class, 'show'])->middleware('throttle:details')->whereNumber('externalCase')->name('external-cases.show');
});

Route::middleware(['auth', 'permission:external_cases.update'])->group(function () {
    Route::get('external-cases/{externalCase}/edit', [ExternalCaseController::class, 'edit'])->whereNumber('externalCase')->name('external-cases.edit');
    Route::put('external-cases/{externalCase}', [ExternalCaseController::class, 'update'])->whereNumber('externalCase')->name('external-cases.update');
});

Route::middleware(['auth', 'permission:external_cases.delete'])->group(function () {
    Route::delete('external-cases/{externalCase}', [ExternalCaseController::class, 'destroy'])->whereNumber('externalCase')->name('external-cases.destroy');
});

// Batches (كشوف): the policy checks the batch's governorate on every route, like the requests above.
Route::middleware(['auth', 'permission:external_cases.batch'])->group(function () {
    Route::get('external-case-batches/create', [ExternalCaseBatchController::class, 'create'])->middleware('throttle:search')->name('external-case-batches.create');
    Route::post('external-case-batches', [ExternalCaseBatchController::class, 'store'])->middleware('throttle:search')->name('external-case-batches.store');
});

Route::middleware(['auth', 'permission:external_cases.view'])->group(function () {
    Route::get('external-case-batches', [ExternalCaseBatchController::class, 'index'])->middleware('throttle:search')->name('external-case-batches.index');
    Route::get('external-case-batches/{externalCaseBatch}', [ExternalCaseBatchController::class, 'show'])
        ->middleware('throttle:details')->whereNumber('externalCaseBatch')->name('external-case-batches.show');
});

Route::middleware(['auth', 'permission:external_cases.print', 'throttle:letter'])->group(function () {
    Route::get('external-case-batches/{externalCaseBatch}/pdf', ExternalCaseBatchPdfController::class)->whereNumber('externalCaseBatch')->name('external-case-batches.pdf');
});

Route::middleware(['auth', 'permission:external_cases.export', 'throttle:export'])->group(function () {
    Route::get('external-case-batches/{externalCaseBatch}/excel', ExternalCaseBatchExcelController::class)->whereNumber('externalCaseBatch')->name('external-case-batches.excel');
});

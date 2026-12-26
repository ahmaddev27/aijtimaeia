<?php

use App\Http\Controllers\SheetCheckController;
use Illuminate\Support\Facades\Route;

// «فحص الكشوفات»: a list of names is checked against the recorded payments. Separate permission entries mean AND.
// The file and everything in it travel in the body, never in the URL.
Route::middleware(['auth', 'permission:case_studies.view', 'permission:persons.view'])->prefix('sheet-check')->name('sheet-check.')->group(function () {
    Route::get('/', [SheetCheckController::class, 'index'])->middleware('throttle:sheet-check')->name('index');
    Route::post('check', [SheetCheckController::class, 'check'])->middleware('throttle:sheet-check')->name('check');
    Route::post('export', [SheetCheckController::class, 'export'])->middleware(['permission:case_studies.export', 'throttle:export'])->name('export');
});

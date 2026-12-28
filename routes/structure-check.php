<?php

use App\Http\Controllers\StructureCheckController;
use Illuminate\Support\Facades\Route;

// «فحص الكشوفات على الهيكل»: a sheet is compared with the registry and nothing is written. Separate permission
// entries mean AND. The file and everything in it travel in the body, never in the URL.
Route::middleware(['auth', 'permission:persons.view'])->prefix('structure-check')->name('structure-check.')->group(function () {
    Route::get('/', [StructureCheckController::class, 'index'])->middleware('throttle:sheet-check')->name('index');
    Route::post('check', [StructureCheckController::class, 'check'])->middleware('throttle:sheet-check')->name('check');
    Route::post('export', [StructureCheckController::class, 'export'])->middleware(['permission:persons.export', 'throttle:export'])->name('export');
});

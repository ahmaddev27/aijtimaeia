<?php

use App\Http\Controllers\PersonReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:reports.view'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('structure', [PersonReportController::class, 'structure'])->name('structure');
    Route::get('tasks', [PersonReportController::class, 'tasks'])->name('tasks');
    Route::get('lists', [PersonReportController::class, 'lists'])->name('lists');
});

// Two separate permissions, both required (AND): the report shows review items.
Route::middleware(['auth', 'permission:reports.view', 'permission:data_review.manage'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('quality', [PersonReportController::class, 'quality'])->name('quality');
});

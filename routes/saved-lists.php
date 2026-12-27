<?php

use App\Http\Controllers\SavedListController;
use App\Http\Controllers\SavedListRowController;
use App\Http\Controllers\SavedListSettleController;
use Illuminate\Support\Facades\Route;

// «الكشوفات المحفوظة»: named lists of people read from a file. Separate permission entries mean AND.
// Changing a list may add and change people of the registry, so it asks for those permissions too.
// The file and the names it holds travel in the body; only the filters of the list's page are in the URL.
$manage = ['permission:saved_lists.manage', 'permission:persons.create', 'permission:persons.update'];

Route::middleware(['auth', 'permission:persons.view', 'permission:saved_lists.view'])->prefix('saved-lists')->name('saved-lists.')->whereNumber(['list', 'row'])->group(function () use ($manage) {
    Route::get('/', [SavedListController::class, 'index'])->middleware('throttle:details')->name('index');
    Route::get('create', [SavedListController::class, 'create'])->middleware([...$manage, 'throttle:details'])->name('create');
    Route::post('preview', [SavedListController::class, 'preview'])->middleware([...$manage, 'throttle:saved-lists'])->name('preview');
    Route::post('/', [SavedListController::class, 'store'])->middleware([...$manage, 'throttle:saved-lists'])->name('store');
    Route::get('{list}', [SavedListController::class, 'show'])->middleware('throttle:details')->name('show');
    Route::patch('{list}', [SavedListController::class, 'update'])->middleware([...$manage, 'throttle:details'])->name('update');
    Route::delete('{list}', [SavedListController::class, 'destroy'])->middleware(['permission:saved_lists.manage', 'permission:persons.delete', 'throttle:details'])->name('destroy');
    Route::get('{list}/export', [SavedListController::class, 'export'])->middleware(['permission:persons.export', 'throttle:export'])->name('export');

    Route::post('{list}/missing', [SavedListSettleController::class, 'addMissing'])->middleware([...$manage, 'throttle:saved-lists'])->name('add-missing');
    Route::post('{list}/differences', [SavedListSettleController::class, 'settleAll'])->middleware([...$manage, 'throttle:saved-lists'])->name('settle-all');

    Route::middleware($manage)->prefix('{list}/rows/{row}')->name('rows.')->group(function () {
        Route::post('candidates', [SavedListRowController::class, 'candidates'])->middleware('throttle:saved-lists')->name('candidates');
        Route::post('search', [SavedListRowController::class, 'search'])->middleware('throttle:search')->name('search');
        Route::put('person', [SavedListRowController::class, 'link'])->middleware('throttle:details')->name('link');
        Route::post('person', [SavedListRowController::class, 'add'])->middleware('throttle:details')->name('add');
        Route::delete('person', [SavedListRowController::class, 'unlink'])->middleware('throttle:details')->name('unlink');
        Route::post('differences', [SavedListSettleController::class, 'differences'])->middleware('throttle:details')->name('differences');
        Route::put('differences', [SavedListSettleController::class, 'settle'])->middleware('throttle:details')->name('differences.settle');
        Route::patch('/', [SavedListRowController::class, 'update'])->middleware('throttle:details')->name('update');
        Route::delete('/', [SavedListRowController::class, 'destroy'])->middleware('throttle:details')->name('destroy');
    });
});

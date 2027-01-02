<?php

use App\Http\Controllers\Martyrs\MartyrController;
use App\Http\Controllers\Martyrs\MartyrUpdateController;
use Illuminate\Support\Facades\Route;

// The martyr records and the decision on the one update a family sends. The export is `exports/martyrs`.
Route::prefix('martyrs')->name('martyrs.')->group(function () {
    Route::middleware(['auth', 'permission:martyrs.view'])->group(function () {
        Route::get('/', [MartyrController::class, 'index'])->middleware('throttle:search')->name('index');
        Route::get('{martyr}', [MartyrController::class, 'show'])->middleware('throttle:details')->whereNumber('martyr')->name('show');
    });

    Route::middleware(['auth', 'permission:martyrs.manage', 'throttle:details'])->group(function () {
        Route::get('create', [MartyrController::class, 'create'])->name('create');
        Route::post('/', [MartyrController::class, 'store'])->name('store');
        Route::get('{martyr}/edit', [MartyrController::class, 'edit'])->whereNumber('martyr')->name('edit');
        Route::put('{martyr}', [MartyrController::class, 'update'])->whereNumber('martyr')->name('update');
        Route::post('updates/{update}/approve', [MartyrUpdateController::class, 'approve'])->whereNumber('update')->name('updates.approve');
        Route::post('updates/{update}/reject', [MartyrUpdateController::class, 'reject'])->whereNumber('update')->name('updates.reject');
    });
});

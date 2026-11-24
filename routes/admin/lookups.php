<?php

use App\Enums\LookupType;
use App\Http\Controllers\Admin\LookupAliasController;
use App\Http\Controllers\Admin\LookupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:lookups.manage'])
    ->prefix('admin/lookups')
    ->name('admin.lookups.')
    ->group(function () {
        Route::get('/', [LookupController::class, 'index'])->name('index');

        Route::prefix('aliases')->name('aliases.')->group(function () {
            Route::get('/', [LookupAliasController::class, 'index'])->name('index');
            Route::post('/', [LookupAliasController::class, 'store'])->name('store');
            Route::delete('{alias}', [LookupAliasController::class, 'destroy'])->whereNumber('alias')->name('destroy');
            Route::post('{alias}/apply', [LookupAliasController::class, 'apply'])->whereNumber('alias')->name('apply');
        });

        Route::post('{type}', [LookupController::class, 'store'])->whereIn('type', LookupType::values())->name('store');
        Route::put('{type}/{id}', [LookupController::class, 'update'])->whereIn('type', LookupType::values())->whereNumber('id')->name('update');
        Route::delete('{type}/{id}', [LookupController::class, 'destroy'])->whereIn('type', LookupType::values())->whereNumber('id')->name('destroy');
    });

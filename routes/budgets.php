<?php

use App\Http\Controllers\BudgetReportController;
use App\Http\Controllers\GovernorateBudgetController;
use Illuminate\Support\Facades\Route;

// The ledger is append-only: there is no update and no delete route, a correction is a new reverse line. The
// Excel and PDF of the report are the generic `exports/budget_report`, which has its own limiter and audit entry.
Route::middleware(['auth', 'permission:budgets.view'])->prefix('budgets')->name('budgets.')->group(function () {
    Route::get('/', [BudgetReportController::class, 'index'])->name('index');
    Route::get('governorates/{governorate}', [GovernorateBudgetController::class, 'show'])
        ->whereNumber('governorate')->name('governorates.show');
});

Route::middleware(['auth', 'permission:budgets.manage', 'remember.confirm', 'throttle:budget-write'])
    ->prefix('budgets')->name('budgets.')->group(function () {
        Route::post('governorates/{governorate}/entries', [GovernorateBudgetController::class, 'store'])
            ->whereNumber('governorate')->name('entries.store');
    });

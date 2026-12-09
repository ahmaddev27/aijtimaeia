<?php

use App\Http\Controllers\BudgetFundController;
use App\Http\Controllers\BudgetReportController;
use App\Http\Controllers\GovernorateBudgetController;
use App\Http\Controllers\MonthlyBudgetController;
use Illuminate\Support\Facades\Route;

// The ledger is append-only: there is no update and no delete route, a correction is a new reverse line. A fund is
// switched off, never deleted. The Excel and PDF of the report are the generic `exports/budget_report`, which has its
// own limiter and audit entry.
Route::middleware(['auth', 'permission:budgets.view'])->prefix('budgets')->name('budgets.')->group(function () {
    Route::get('/', [BudgetReportController::class, 'index'])->name('index');
    Route::get('governorates/{governorate}', [GovernorateBudgetController::class, 'show'])
        ->whereNumber('governorate')->name('governorates.show');
    Route::get('funds/{fund}', [GovernorateBudgetController::class, 'showFund'])
        ->whereNumber('fund')->name('funds.show');
});

Route::middleware(['auth', 'permission:budgets.manage'])->prefix('budgets')->name('budgets.')->group(function () {
    Route::get('monthly', [MonthlyBudgetController::class, 'edit'])->name('monthly.edit');
    Route::get('funds', [BudgetFundController::class, 'index'])->name('funds.index');
});

Route::middleware(['auth', 'permission:budgets.manage', 'throttle:budget-write'])
    ->prefix('budgets')->name('budgets.')->group(function () {
        Route::put('monthly', [MonthlyBudgetController::class, 'update'])->name('monthly.update');
        Route::post('funds', [BudgetFundController::class, 'store'])->name('funds.store');
        Route::patch('funds/{fund}', [BudgetFundController::class, 'update'])->whereNumber('fund')->name('funds.update');
        Route::post('governorates/{governorate}/entries', [GovernorateBudgetController::class, 'store'])
            ->whereNumber('governorate')->name('entries.store');
        Route::post('funds/{fund}/entries', [GovernorateBudgetController::class, 'store'])
            ->whereNumber('fund')->name('funds.entries.store');
    });

<?php

use App\Http\Controllers\DisbursementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:disbursements.view'])->group(function () {
    Route::get('disbursements', [DisbursementController::class, 'index'])->middleware('throttle:disbursement-search')->name('disbursements.index');
    Route::get('disbursements/{caseStudy}', [DisbursementController::class, 'show'])->middleware('throttle:disbursement-search')->whereNumber('caseStudy')->name('disbursements.show');
});

// Each action needs its own permission; the state of the study is checked again under a row lock.
Route::middleware(['auth', 'throttle:disbursement-write'])->group(function () {
    Route::post('disbursements/{caseStudy}/approve', [DisbursementController::class, 'approve'])
        ->middleware('permission:disbursements.approve')->whereNumber('caseStudy')->name('disbursements.approve');
    Route::post('disbursements/{caseStudy}/reject', [DisbursementController::class, 'reject'])
        ->middleware('permission:disbursements.reject')->whereNumber('caseStudy')->name('disbursements.reject');
    Route::post('disbursements/{caseStudy}/revert', [DisbursementController::class, 'revert'])
        ->middleware('permission:disbursements.revert')->whereNumber('caseStudy')->name('disbursements.revert');
});

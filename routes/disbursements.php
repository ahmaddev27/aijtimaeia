<?php

use App\Http\Controllers\DisbursementController;
use App\Http\Controllers\ExternalDisbursementController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:disbursements.view'])->group(function () {
    Route::get('disbursements', [DisbursementController::class, 'index'])->middleware('throttle:disbursement-search')->name('disbursements.index');
    Route::get('disbursements/{caseStudy}', [DisbursementController::class, 'show'])->middleware('throttle:disbursement-search')->whereNumber('caseStudy')->name('disbursements.show');
});

// Money actions also need the password once on a session restored from «تذكرني» (remember.confirm), after the permission.
// Each action needs its own permission; the state of the study is checked again under a row lock.
Route::middleware(['auth', 'throttle:disbursement-write'])->group(function () {
    Route::post('disbursements/{caseStudy}/approve', [DisbursementController::class, 'approve'])
        ->middleware(['permission:disbursements.approve', 'remember.confirm'])->whereNumber('caseStudy')->name('disbursements.approve');
    Route::post('disbursements/{caseStudy}/reject', [DisbursementController::class, 'reject'])
        ->middleware(['permission:disbursements.reject', 'remember.confirm'])->whereNumber('caseStudy')->name('disbursements.reject');
    Route::post('disbursements/{caseStudy}/revert', [DisbursementController::class, 'revert'])
        ->middleware(['permission:disbursements.revert', 'remember.confirm'])->whereNumber('caseStudy')->name('disbursements.revert');
});

// The humanitarian cases (#207) have their own routes under the same permissions. The governorate scope is checked by
// ExternalCasePolicy in the request, and the batch and the status are checked again under a row lock by the service.
Route::middleware(['auth', 'permission:disbursements.view'])->group(function () {
    Route::get('external-disbursements/{externalCase}', [ExternalDisbursementController::class, 'show'])
        ->middleware('throttle:disbursement-search')->whereNumber('externalCase')->name('external-disbursements.show');
});

Route::middleware(['auth', 'throttle:disbursement-write'])->group(function () {
    Route::post('external-disbursements/{externalCase}/approve', [ExternalDisbursementController::class, 'approve'])
        ->middleware(['permission:disbursements.approve', 'remember.confirm'])->whereNumber('externalCase')->name('external-disbursements.approve');
    Route::post('external-disbursements/{externalCase}/reject', [ExternalDisbursementController::class, 'reject'])
        ->middleware(['permission:disbursements.reject', 'remember.confirm'])->whereNumber('externalCase')->name('external-disbursements.reject');
    Route::post('external-disbursements/{externalCase}/revert', [ExternalDisbursementController::class, 'revert'])
        ->middleware(['permission:disbursements.revert', 'remember.confirm'])->whereNumber('externalCase')->name('external-disbursements.revert');
});

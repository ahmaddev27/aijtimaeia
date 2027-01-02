<?php

use App\Http\Controllers\CaseStudyController;
use App\Http\Controllers\CaseStudyCreationController;
use App\Http\Controllers\CaseStudyImportController;
use App\Http\Controllers\CaseStudyLetterController;
use App\Http\Controllers\CaseStudyPersonController;
use App\Http\Controllers\CaseStudyRepeatController;
use App\Http\Controllers\CaseStudyShowController;
use Illuminate\Support\Facades\Route;

// One letter is not an export: it has its own limiter and is outside the hourly export quota.
Route::middleware(['auth', 'permission:case_studies.print', 'throttle:letter'])->group(function () {
    Route::get('case-studies/{caseStudy}/letter', CaseStudyLetterController::class)->name('case-studies.letter');
});

// Needs three permissions: separate entries mean AND. The study's state is checked again under a row lock by the service.
Route::middleware(['auth', 'permission:case_studies.view', 'permission:case_studies.create', 'permission:disbursements.approve', 'throttle:disbursement-write'])->group(function () {
    Route::post('case-studies/{caseStudy}/repeat', [CaseStudyRepeatController::class, 'store'])->whereNumber('caseStudy')->name('case-studies.repeat');
});

Route::middleware(['auth', 'permission:case_studies.view'])->group(function () {
    Route::get('case-studies', [CaseStudyController::class, 'index'])->middleware('throttle:search')->name('case-studies.index');
});

// The Excel import (issue #253). Super admin only by default. The preview and the import share one tight limiter, since
// both read and check the whole file. The page has its own: a save that used up the limit still has to show its result.
Route::middleware(['auth', 'permission:case_studies.import'])->prefix('case-studies/import')->name('case-studies.import.')->group(function () {
    Route::get('/', [CaseStudyImportController::class, 'create'])->middleware('throttle:details')->name('create');
    Route::get('template', [CaseStudyImportController::class, 'template'])->middleware('throttle:details')->name('template');
    Route::post('preview', [CaseStudyImportController::class, 'preview'])->middleware('throttle:case-study-import')->name('preview');
    Route::post('/', [CaseStudyImportController::class, 'store'])->middleware('throttle:case-study-import')->name('store');
});

// Registered before any {caseStudy} route so "export" is never read as an id.
Route::middleware(['auth', 'permission:case_studies.export', 'throttle:export'])->group(function () {
    Route::get('case-studies/export', [CaseStudyController::class, 'export'])->name('case-studies.export');
});

Route::middleware(['auth', 'permission:case_studies.delete'])->group(function () {
    // A fixed path, so «bulk-delete» is never read as an id; the studies travel in the body.
    Route::post('case-studies/bulk-delete', [CaseStudyController::class, 'bulkDestroy'])->name('case-studies.bulk-destroy');
    Route::delete('case-studies/{caseStudy}', [CaseStudyController::class, 'destroy'])
        ->whereNumber('caseStudy')
        ->name('case-studies.destroy');
});

Route::middleware(['auth', 'permission:case_studies.create'])->group(function () {
    Route::get('case-studies/create', [CaseStudyCreationController::class, 'create'])->name('case-studies.create');
    Route::post('case-studies', [CaseStudyCreationController::class, 'store'])->name('case-studies.store');

    // The national id travels in the body, never in the URL, and has its own limiter.
    Route::post('case-studies/lookup-person', [CaseStudyCreationController::class, 'lookupPerson'])
        ->middleware('throttle:case-study-lookup')->name('case-studies.lookup-person');
    // Asked while a name is typed, so it has a wider limiter of its own; the name stays in the body too.
    Route::post('case-studies/close-names', [CaseStudyCreationController::class, 'closeNames'])
        ->middleware('throttle:case-study-names')->name('case-studies.close-names');

    // Needs two permissions: separate entries mean AND, so a missing persons.update is a route-level 403.
    Route::post('case-studies/with-person-update', [CaseStudyCreationController::class, 'storeWithPersonUpdate'])
        ->middleware('permission:persons.update')->name('case-studies.store-with-update');
});

Route::middleware(['auth', 'permission:case_studies.view'])->group(function () {
    Route::get('case-studies/{caseStudy}', [CaseStudyShowController::class, 'show'])->middleware('throttle:details')->whereNumber('caseStudy')->name('case-studies.show');
});

// The edit page shows one person's case, so it counts as a details page. A save can move a payment, so it shares the
// limiter of the disbursements; the money itself needs two more permissions (CaseStudyPolicy::editDisbursement).
Route::middleware(['auth', 'permission:case_studies.update'])->group(function () {
    Route::get('case-studies/{caseStudy}/edit', [CaseStudyController::class, 'edit'])->middleware('throttle:details')->whereNumber('caseStudy')->name('case-studies.edit');
    Route::put('case-studies/{caseStudy}', [CaseStudyController::class, 'update'])->middleware('throttle:disbursement-write')->whereNumber('caseStudy')->name('case-studies.update');
});

// «استبدال الاسم»: the typed name travels in the body. A disbursed study also needs editDisbursement (the request).
Route::middleware(['auth', 'permission:case_studies.update'])->group(function () {
    Route::post('case-studies/{caseStudy}/person-search', [CaseStudyPersonController::class, 'search'])
        ->middleware('throttle:case-study-names')->whereNumber('caseStudy')->name('case-studies.person.search');
    Route::put('case-studies/{caseStudy}/person', [CaseStudyPersonController::class, 'update'])
        ->middleware('throttle:disbursement-write')->whereNumber('caseStudy')->name('case-studies.person.update');
});

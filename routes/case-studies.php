<?php

use App\Http\Controllers\CaseStudyController;
use App\Http\Controllers\CaseStudyLetterController;
use Illuminate\Support\Facades\Route;

// One letter is not an export: it has its own limiter and is outside the hourly export quota.
Route::middleware(['auth', 'permission:case_studies.print', 'throttle:letter'])->group(function () {
    Route::get('case-studies/{caseStudy}/letter', CaseStudyLetterController::class)->name('case-studies.letter');
});

Route::middleware(['auth', 'permission:case_studies.view'])->group(function () {
    Route::get('case-studies', [CaseStudyController::class, 'index'])->name('case-studies.index');
});

// Registered before any {caseStudy} route so "export" is never read as an id.
Route::middleware(['auth', 'permission:case_studies.export', 'throttle:export'])->group(function () {
    Route::get('case-studies/export', [CaseStudyController::class, 'export'])->name('case-studies.export');
});

Route::middleware(['auth', 'permission:case_studies.delete'])->group(function () {
    Route::delete('case-studies/{caseStudy}', [CaseStudyController::class, 'destroy'])
        ->whereNumber('caseStudy')
        ->name('case-studies.destroy');
});

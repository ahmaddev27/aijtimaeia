<?php

use App\Http\Controllers\PendingCaseStudyController;
use Illuminate\Support\Facades\Route;

// `disbursements/pending` never meets `disbursements/{caseStudy}`: that one is `whereNumber`. The Excel and PDF files
// are the unified export `exports/pending_case_studies`, which needs `disbursements.view` AND `case_studies.export`.
Route::middleware(['auth', 'permission:disbursements.view', 'throttle:60,1'])->group(function () {
    Route::get('disbursements/pending', [PendingCaseStudyController::class, 'index'])->name('disbursements.pending');
});

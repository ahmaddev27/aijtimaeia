<?php

use App\Http\Controllers\CaseStudyLetterController;
use Illuminate\Support\Facades\Route;

// One letter is not an export: it has its own limiter and is outside the hourly export quota.
Route::middleware(['auth', 'permission:case_studies.print', 'throttle:letter'])->group(function () {
    Route::get('case-studies/{caseStudy}/letter', CaseStudyLetterController::class)->name('case-studies.letter');
});

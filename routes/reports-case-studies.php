<?php

use App\Http\Controllers\CaseStudyReportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:reports.view'])->prefix('reports')->name('reports.')->group(function () {
    Route::get('case-studies', [CaseStudyReportController::class, 'caseStudies'])->name('case-studies');
    Route::get('disbursements', [CaseStudyReportController::class, 'disbursements'])->name('disbursements');
});

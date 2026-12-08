<?php

use App\Http\Controllers\Admin\DataCopyController;
use Illuminate\Support\Facades\Route;

// The page needs only the permission. A download also needs a recent password confirmation and passes the hourly
// limit, counted after the confirmation so being sent to the confirm page does not use an attempt.
// tests/Feature/DataCopy/DataCopyExcelTest.php and DataCopySqlTest.php cover the downloads (403, the confirmation redirect, the lock, the audit).
Route::middleware(['auth', 'permission:data.export_full', 'remember.confirm'])->prefix('admin/data-copy')->name('admin.data-copy.')->group(function () {
    Route::get('/', [DataCopyController::class, 'index'])->name('index');

    Route::middleware(['password.confirm', 'throttle:data-copy'])->group(function () {
        Route::get('excel', [DataCopyController::class, 'excel'])->name('excel');
        Route::get('sql', [DataCopyController::class, 'sql'])->name('sql');
    });
});

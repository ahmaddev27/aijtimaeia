<?php

use App\Http\Controllers\Admin\DataCopyController;
use Illuminate\Support\Facades\Route;

// The page needs only the permission. A download also needs a password confirmation made in the last 5 minutes (the
// same 300 seconds as the audit wipe, not the 3 hours of `auth.password_timeout`) and passes the hourly
// limit, counted after the confirmation so being sent to the confirm page does not use an attempt.
// tests/Feature/DataCopy/DataCopyExcelTest.php and DataCopySqlTest.php cover the downloads (403, the confirmation redirect, the lock, the audit).
Route::middleware(['auth', 'permission:data.export_full'])->prefix('admin/data-copy')->name('admin.data-copy.')->group(function () {
    Route::get('/', [DataCopyController::class, 'index'])->name('index');

    Route::middleware(['password.confirm:password.confirm,300', 'throttle:data-copy'])->group(function () {
        Route::get('excel', [DataCopyController::class, 'excel'])->name('excel');
        Route::get('sql', [DataCopyController::class, 'sql'])->name('sql');
    });
});

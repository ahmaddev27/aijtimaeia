<?php

use App\Http\Controllers\ExportController;
use Illuminate\Support\Facades\Route;

// The permission comes from the table's definition and is checked by the request and the export manager, so there is
// no `permission:` middleware here; tests/Feature/Export/ExportDownloadTest.php answers 403 for every type.
Route::middleware(['auth', 'remember.confirm', 'throttle:export'])->group(function () {
    Route::get('exports/{type}', [ExportController::class, 'download'])->where('type', '[a-z_]+')->name('exports.download');
});

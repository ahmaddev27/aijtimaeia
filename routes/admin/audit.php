<?php

use App\Http\Controllers\Admin\AuditLogController;
use Illuminate\Support\Facades\Route;

// The audit trail is append-only: there is deliberately no store, update or destroy route.
Route::middleware(['auth', 'permission:audit.view'])->prefix('admin/audit')->name('audit.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('export', [AuditLogController::class, 'export'])->middleware(['remember.confirm', 'throttle:export'])->name('export');
});

<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\AuditLogWipeController;
use Illuminate\Support\Facades\Route;

// The audit trail is append-only: there is no store or update route, and one owner-approved wipe (FR-AUD-05).
Route::middleware(['auth', 'permission:audit.view'])->prefix('admin/audit')->name('audit.')->group(function () {
    Route::get('/', [AuditLogController::class, 'index'])->name('index');
    Route::get('export', [AuditLogController::class, 'export'])->middleware(['remember.confirm', 'throttle:export'])->name('export');
});

// Super admin only, by role through the `wipe-audit-log` gate, never by a permission someone could be given (so a
// system manager holding audit.view gets 403). The password is asked afresh (confirmed within the last 5 minutes) even in a remembered session, and the
// limit (its own middleware, since `throttle` is sorted before the checks above) is counted after the confirmation,
// so being sent to the confirm page does not use an attempt.
// tests/Feature/Audit/AuditWipeTest.php covers it.
Route::middleware(['auth', 'can:wipe-audit-log', 'remember.confirm', 'password.confirm:password.confirm,300', 'throttle.audit-wipe'])
    ->delete('admin/audit', AuditLogWipeController::class)->name('audit.wipe');

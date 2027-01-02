<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\HomeRedirectController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeRedirectController::class)->name('home');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

require __DIR__.'/settings.php';

require __DIR__.'/admin/roles.php';
require __DIR__.'/admin/users.php';
require __DIR__.'/admin/governorate-accounts.php';
require __DIR__.'/governorate.php';
require __DIR__.'/incoming-letters.php';
require __DIR__.'/admin/audit.php';
require __DIR__.'/persons.php';
require __DIR__.'/case-studies.php';
require __DIR__.'/correspondences.php';
require __DIR__.'/external-cases.php';
require __DIR__.'/admin/data-reviews.php';
require __DIR__.'/admin/lookups.php';
require __DIR__.'/admin/letter-settings.php';
require __DIR__.'/admin/data-copy.php';
require __DIR__.'/admin/intake.php';
require __DIR__.'/admin/martyrs.php';
require __DIR__.'/dashboard.php';
require __DIR__.'/disbursements.php';

require __DIR__.'/exports.php';
require __DIR__.'/reports-persons.php';

require __DIR__.'/reports-case-studies.php';
require __DIR__.'/disbursements-pending.php';

require __DIR__.'/budgets.php';
require __DIR__.'/sheet-check.php';

require __DIR__.'/saved-lists.php';

require __DIR__.'/structure-check.php';

<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// The `dashboard` page itself is in routes/web.php (any signed-in user); only the numbers need `reports.view`.
Route::middleware(['auth', 'permission:reports.view'])->group(function () {
    Route::get('dashboard/stats', [DashboardController::class, 'stats'])->name('dashboard.stats');
});

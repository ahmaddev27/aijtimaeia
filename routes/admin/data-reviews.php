<?php

use App\Http\Controllers\Admin\DataReviewController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:data_review.manage'])
    ->prefix('admin/data-reviews')
    ->name('admin.data-reviews.')
    ->group(function () {
        Route::get('/', [DataReviewController::class, 'index'])->name('index');
        Route::get('export', [DataReviewController::class, 'export'])->middleware('throttle:10,1')->name('export');
        Route::put('{review}/resolve', [DataReviewController::class, 'resolve'])->whereNumber('review')->name('resolve');
    });

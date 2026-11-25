<?php

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware('auth')->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';

require __DIR__.'/admin/roles.php';
require __DIR__.'/admin/users.php';
require __DIR__.'/admin/audit.php';
require __DIR__.'/persons.php';
require __DIR__.'/case-studies.php';
require __DIR__.'/admin/data-reviews.php';
require __DIR__.'/admin/lookups.php';
require __DIR__.'/admin/letter-settings.php';

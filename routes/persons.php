<?php

use App\Http\Controllers\PersonController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:persons.view', 'throttle:search'])->group(function () {
    Route::get('persons', [PersonController::class, 'index'])->name('persons.index');
});

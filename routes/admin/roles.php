<?php

use App\Http\Controllers\Admin\RoleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'permission:roles.manage', 'remember.confirm'])->prefix('admin/roles')->name('roles.')->group(function () {
    Route::get('/', [RoleController::class, 'index'])->name('index');
    Route::post('/', [RoleController::class, 'store'])->name('store');
    Route::put('matrix', [RoleController::class, 'updateMatrix'])->name('matrix.update');
    Route::put('{role}', [RoleController::class, 'update'])->whereNumber('role')->name('update');
    Route::delete('{role}', [RoleController::class, 'destroy'])->whereNumber('role')->name('destroy');
});

<?php

use App\Http\Controllers\Admin\IntakeTicketController;
use App\Http\Controllers\Admin\MemberIntakeController;
use Illuminate\Support\Facades\Route;

// Tickets and monthly quotas. The download is the generic `exports/intake_tickets`, which has its own limiter.
// `intake-reveal` and `intake-write` are per-user limiters (AppServiceProvider); reveal and generate answer JSON
// because the numbers must not pass through the session.
Route::middleware(['auth', 'permission:intake_tickets.manage'])
    ->prefix('admin/intake-tickets')
    ->name('admin.intake-tickets.')
    ->group(function () {
        Route::get('/', [IntakeTicketController::class, 'index'])->name('index');

        Route::middleware('throttle:intake-write')->group(function () {
            Route::post('generate', [IntakeTicketController::class, 'generate'])->name('generate');
            Route::post('revoke-all', [IntakeTicketController::class, 'revokeAll'])->name('revoke-all');
            Route::patch('{ticket}', [IntakeTicketController::class, 'updateNote'])->whereNumber('ticket')->name('note');
            Route::post('{ticket}/revoke', [IntakeTicketController::class, 'revoke'])->whereNumber('ticket')->name('revoke');
        });

        Route::post('{ticket}/reveal', [IntakeTicketController::class, 'reveal'])
            ->whereNumber('ticket')->middleware('throttle:intake-reveal')->name('reveal');
    });

// The switch of each governorate's request link. The permission opens the page; the governorate scope is the service's.
Route::middleware(['auth', 'permission:member_requests.toggle_intake'])
    ->prefix('admin/member-intake')
    ->name('admin.member-intake.')
    ->group(function () {
        Route::get('/', [MemberIntakeController::class, 'index'])->name('index');
        Route::put('governorates/{governorate}', [MemberIntakeController::class, 'update'])
            ->whereNumber('governorate')->middleware('throttle:intake-write')->name('update');
    });

// The monthly quota stays with the administrator: a governorate user may hand out tickets but never raise the quota.
Route::middleware(['auth', 'permission:intake_tickets.set_quota', 'throttle:intake-write'])
    ->put('admin/intake-tickets/quota', [IntakeTicketController::class, 'setQuota'])
    ->name('admin.intake-tickets.quota');

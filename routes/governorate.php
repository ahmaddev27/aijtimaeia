<?php

use App\Http\Controllers\Governorate\MemberRequestController;
use Illuminate\Support\Facades\Route;

// The portal of a governorate account (#254). `governorate.portal` keeps staff out (403); the services bind every read
// to the account's own governorate. A governorate account cannot reach any other route (ConfineGovernorateAccounts).
Route::middleware(['auth', 'governorate.portal', 'throttle:governorate-portal'])
    ->prefix('governorate')
    ->name('governorate.')
    ->group(function () {
        Route::middleware('permission:member_requests.view')->group(function () {
            Route::redirect('/', '/governorate/member-requests')->name('home');
            Route::get('member-requests', [MemberRequestController::class, 'index'])->name('member-requests.index');
            Route::get('member-requests/{memberRequest}', [MemberRequestController::class, 'show'])
                ->whereNumber('memberRequest')->name('member-requests.show');
        });
    });

<?php

use App\Http\Controllers\Governorate\LetterController;
use App\Http\Controllers\Governorate\LetterPdfController;
use App\Http\Controllers\Governorate\MemberRequestController;
use App\Http\Controllers\Governorate\MemberRequestReviewController;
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

        // The decision on a request of the account's governorate (#255); a request already sent in a letter is final.
        Route::middleware('permission:member_requests.review')->group(function () {
            Route::post('member-requests/{memberRequest}/approve', [MemberRequestReviewController::class, 'approve'])
                ->whereNumber('memberRequest')->name('member-requests.approve');
            Route::post('member-requests/{memberRequest}/reject', [MemberRequestReviewController::class, 'reject'])
                ->whereNumber('memberRequest')->name('member-requests.reject');
        });

        // The letters to the committee (#255) hold names and id numbers, so every page of them re-confirms the password
        // after a remember-me sign-in.
        Route::middleware(['permission:member_requests.send_letter', 'remember.confirm', 'throttle:governorate-letters'])->group(function () {
            Route::get('letters', [LetterController::class, 'index'])->name('letters.index');
            Route::get('letters/create', [LetterController::class, 'create'])->name('letters.create');
            Route::post('letters', [LetterController::class, 'store'])->name('letters.store');
            Route::get('letters/{letter}', [LetterController::class, 'show'])->whereNumber('letter')->name('letters.show');
            Route::get('letters/{letter}/pdf', LetterPdfController::class)->whereNumber('letter')->name('letters.pdf');
        });
    });

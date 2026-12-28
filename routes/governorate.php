<?php

use App\Http\Controllers\Governorate\CaseController;
use App\Http\Controllers\Governorate\CaseImportController;
use App\Http\Controllers\Governorate\HomeController;
use App\Http\Controllers\Governorate\LetterController;
use App\Http\Controllers\Governorate\LetterFileController;
use App\Http\Controllers\Governorate\MemberRequestController;
use App\Http\Controllers\Governorate\MemberRequestReviewController;
use Illuminate\Support\Facades\Route;

// The portal of a governorate account (#254). `governorate.portal` keeps staff out (403); the services bind every read
// to the account's own governorate. A governorate account cannot reach any other route (ConfineGovernorateAccounts).
Route::middleware(['auth', 'governorate.portal', 'throttle:governorate-portal'])
    ->prefix('governorate')
    ->name('governorate.')
    ->group(function () {
        // The page that opens after sign-in (#281): the month's numbers of the account's own governorate. Every governorate
        // account may open it, so it needs no permission of its own; each number links only to a list the account can reach.
        Route::get('/', [HomeController::class, 'show'])->name('home');

        Route::middleware('permission:member_requests.view')->group(function () {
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

        // Cases the governorate adds itself (#263), by national id or from Excel: accepted at once, no ticket. The file is
        // read and checked in full on every call, so the whole group shares one tight limit.
        Route::middleware(['permission:member_requests.add', 'throttle:governorate-cases'])->prefix('cases')->name('cases.')->group(function () {
            Route::get('create', [CaseController::class, 'create'])->name('create');
            Route::post('lookup', [CaseController::class, 'lookup'])->name('lookup');
            Route::post('/', [CaseController::class, 'store'])->name('store');
            Route::get('import', [CaseImportController::class, 'create'])->name('import.create');
            Route::get('import/template', [CaseImportController::class, 'template'])->name('import.template');
            Route::post('import/preview', [CaseImportController::class, 'preview'])->name('import.preview');
            Route::post('import', [CaseImportController::class, 'store'])->name('import.store');
        });

        // The letters to the committee (#255) hold names and id numbers, so they sit behind their own permission and limit.
        Route::middleware(['permission:member_requests.send_letter', 'throttle:governorate-letters'])->group(function () {
            Route::get('letters', [LetterController::class, 'index'])->name('letters.index');
            Route::get('letters/create', [LetterController::class, 'create'])->name('letters.create');
            Route::post('letters', [LetterController::class, 'store'])->name('letters.store');
            Route::get('letters/{letter}', [LetterController::class, 'show'])->whereNumber('letter')->name('letters.show');
            Route::get('letters/{letter}/pdf', [LetterFileController::class, 'pdf'])->whereNumber('letter')->name('letters.pdf');
            Route::get('letters/{letter}/word', [LetterFileController::class, 'word'])->whereNumber('letter')->name('letters.word');
        });
    });

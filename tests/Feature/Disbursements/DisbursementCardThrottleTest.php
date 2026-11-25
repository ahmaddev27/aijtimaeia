<?php

use Illuminate\Support\Facades\Route;

// The card returns personal data, so opening it is rate limited like the search.
it('throttles the study card with the disbursement search limiter', function () {
    expect(Route::getRoutes()->getByName('disbursements.show')->gatherMiddleware())
        ->toContain('throttle:disbursement-search');
});

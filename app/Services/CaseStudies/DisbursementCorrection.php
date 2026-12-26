<?php

namespace App\Services\CaseStudies;

use App\Enums\Currency;

/** The money of a payment that was already made, as the edit form sends it back: all of it, and what its page had shown. */
final readonly class DisbursementCorrection
{
    /**
     * @param  string  $amount  with exactly two decimals
     * @param  int|null  $governorateId  a governorate chosen instead of the study's own; never together with a fund
     * @param  string  $day  the day of the payment, `Y-m-d` in the business zone
     * @param  string  $seen  the digest the page got with the money (DisbursementCorrectionService::digest())
     */
    public function __construct(
        public string $amount,
        public Currency $currency,
        public ?int $fundId,
        public ?int $governorateId,
        public string $day,
        public string $seen,
    ) {}
}

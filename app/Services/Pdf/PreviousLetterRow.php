<?php

namespace App\Services\Pdf;

use Carbon\CarbonInterface;

/** One row of the previous-letters table (FR-LTR-06). */
final readonly class PreviousLetterRow
{
    public function __construct(
        public string $name,
        public string $nationalId,
        public string $amountWithCurrency,
        public CarbonInterface $issuedAt,
        public string $statusLabel,
    ) {}
}

<?php

namespace App\Services\Pdf;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use Carbon\CarbonInterface;

/**
 * Everything the correspondence prints. It comes only from what the letter itself stores, never from the current
 * settings or the current amounts, so a reprint changes only after an edit of one of its studies refreshed the letter.
 */
final readonly class CorrespondenceData
{
    /**
     * @param  list<CorrespondenceLine>  $lines
     * @param  bool  $showGovernorate  a group letter of several governorates: its table gets a «المحافظة» column
     * @param  list<string>  $originGovernorates  the governorates that sent the studies of a group letter
     * @param  list<string>  $originSenders  the committees and the others that sent them
     */
    public function __construct(
        public CorrespondenceKind $kind,
        public string $outgoingNumber,
        public CarbonInterface $issuedAt,
        public string $recipientName,
        public string $recipientTitle,
        public string $signatoryName,
        public string $signatoryTitle,
        public Currency $currency,
        public string $totalAmount,
        public ?string $governorateName,
        public ?string $reason,
        public array $lines,
        public bool $showGovernorate = false,
        public array $originGovernorates = [],
        public array $originSenders = [],
    ) {}
}

<?php

namespace App\Services\Pdf;

use App\Enums\CorrespondenceKind;
use App\Enums\Currency;
use Carbon\CarbonInterface;

/**
 * Everything the correspondence prints. It comes only from the stored snapshots of the letter and of its studies,
 * never from the current settings or the current amounts, so a reprint never changes.
 */
final readonly class CorrespondenceData
{
    /**
     * @param  list<CorrespondenceLine>  $lines
     * @param  bool  $showGovernorate  a group letter of several governorates: its table gets a «المحافظة» column and its text names none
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
    ) {}
}

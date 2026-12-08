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
     * @param  list<array{name: string, title: string}>  $signatories  one or two, in print order
     */
    public function __construct(
        public CorrespondenceKind $kind,
        public string $outgoingNumber,
        public CarbonInterface $issuedAt,
        public string $recipientName,
        public string $recipientTitle,
        public array $signatories,
        public Currency $currency,
        public string $totalAmount,
        public ?string $governorateName,
        public ?string $reason,
        public array $lines,
    ) {}
}

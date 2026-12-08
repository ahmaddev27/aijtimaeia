<?php

namespace App\Services\Pdf;

use Carbon\CarbonImmutable;

/**
 * What the batch (كشف) PDF prints. Rows hold the request's frozen person data; `totals` is one text per currency
 * («300 دولار»), never a sum across currencies.
 */
final readonly class ExternalCaseBatchDocument
{
    /**
     * @param  list<array{serial: int, name: string, nationalId: string, familySize: int, amountText: string, outgoing: string}>  $rows
     * @param  list<string>  $totals
     */
    public function __construct(
        public string $batchNumber,
        public CarbonImmutable $issuedAt,
        public string $governorate,
        public string $issuerName,
        public array $rows,
        public array $totals,
    ) {}
}

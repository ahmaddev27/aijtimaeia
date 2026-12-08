<?php

namespace App\Services\Pdf;

use Carbon\CarbonImmutable;

/**
 * What the governorate letter PDF prints: only what the saved letter holds (its snapshot), never the live requests.
 */
final readonly class GovernorateLetterDocument
{
    /**
     * @param  list<array{serial: int, name: string, nationalId: string, phone: string, region: string, summary: string}>  $rows
     */
    public function __construct(
        public string $letterNumber,
        public CarbonImmutable $letterDate,
        public string $governorate,
        public string $accountName,
        public ?string $note,
        public array $rows,
    ) {}
}

<?php

namespace App\Services\Pdf;

use Carbon\CarbonImmutable;

/**
 * What the governorate letter PDF prints: only what the saved letter holds (its snapshot), never the live requests.
 */
final readonly class GovernorateLetterDocument
{
    /**
     * @param  list<array{serial: int, name: string, nationalId: string, phone: string, region: string, summary: string, proposed?: string|null}>  $rows  `proposed` is «150 شيكل», or null for a letter sent before proposals existed
     * @param  list<string>  $proposedTotals  one total per currency, «450 شيكل»; empty when the letter has no proposals
     */
    public function __construct(
        public string $letterNumber,
        public CarbonImmutable $letterDate,
        public string $governorate,
        public string $accountName,
        public ?string $note,
        public array $rows,
        public array $proposedTotals = [],
    ) {}

    /** The column and the totals appear only on a letter that holds proposals, so an old letter prints as it always did. */
    public function hasProposals(): bool
    {
        return $this->proposedTotals !== [];
    }

    /** «40 دولار - 300 شيكل»: one total per currency; null when the letter has no proposals. */
    public function totalLine(): ?string
    {
        return $this->hasProposals() ? implode(' - ', $this->proposedTotals) : null;
    }
}

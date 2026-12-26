<?php

namespace App\Services\Budgets;

/** Which budget line a figure belongs to: a governorate or a fund, never both. */
final readonly class BudgetLineRef
{
    private function __construct(public ?int $governorateId, public ?int $fundId) {}

    public static function governorate(int $id): self
    {
        return new self($id, null);
    }

    public static function fund(int $id): self
    {
        return new self(null, $id);
    }

    /**
     * The line a disbursed record is charged to: its fund, else the governorate chosen for it, else its own governorate
     * (null when none). The SQL twin of this rule is `EloquentGovernorateBudgetRepository::CHARGED_GOVERNORATE`.
     */
    public static function charged(?int $governorateId, ?int $fundId, ?int $chosenGovernorateId = null): ?self
    {
        return match (true) {
            $fundId !== null => self::fund($fundId),
            $chosenGovernorateId !== null => self::governorate($chosenGovernorateId),
            $governorateId !== null => self::governorate($governorateId),
            default => null,
        };
    }

    /**
     * The governorate chosen for a payment as it is stored and shown: the record's own one is no choice at all. Some rows
     * hold it because an approval stores what it was sent, so a reader applies the rule as well as a writer.
     */
    public static function chosen(?int $chosenGovernorateId, ?int $ownGovernorateId): ?int
    {
        return $chosenGovernorateId === $ownGovernorateId ? null : $chosenGovernorateId;
    }

    public function key(): string
    {
        return $this->fundId !== null ? 'f'.$this->fundId : 'g'.$this->governorateId;
    }

    public function isFund(): bool
    {
        return $this->fundId !== null;
    }
}

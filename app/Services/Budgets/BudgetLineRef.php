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

    /** The line a disbursed record is charged to: its fund when it has one, else its own governorate (null when neither). */
    public static function charged(?int $governorateId, ?int $fundId): ?self
    {
        return match (true) {
            $fundId !== null => self::fund($fundId),
            $governorateId !== null => self::governorate($governorateId),
            default => null,
        };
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

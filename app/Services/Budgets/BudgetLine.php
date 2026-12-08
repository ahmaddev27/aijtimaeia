<?php

namespace App\Services\Budgets;

use App\Enums\Currency;
use App\Support\MinorUnits;

/** One governorate in one currency (or the total of a currency, with no governorate), in whole minor units. */
final readonly class BudgetLine
{
    public function __construct(
        public ?int $governorateId,
        public Currency $currency,
        public int $allocated,
        public int $studies,
        public int $external,
    ) {}

    public function spent(): int
    {
        return $this->studies + $this->external;
    }

    /** Negative when more was spent than allocated, and for a governorate with spending and no allocation. */
    public function remaining(): int
    {
        return $this->allocated - $this->spent();
    }

    /** @return array{allocated: string, studies: string, external: string, spent: string, remaining: string} */
    public function decimals(): array
    {
        return [
            'allocated' => MinorUnits::toDecimal($this->allocated),
            'studies' => MinorUnits::toDecimal($this->studies),
            'external' => MinorUnits::toDecimal($this->external),
            'spent' => MinorUnits::toDecimal($this->spent()),
            'remaining' => MinorUnits::toDecimal($this->remaining()),
        ];
    }
}

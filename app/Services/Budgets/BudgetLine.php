<?php

namespace App\Services\Budgets;

use App\Support\MinorUnits;

/**
 * One row of the monthly sheet, in whole minor units of one currency: spent this month, the monthly amount, the
 * carry-over from before the month (it may be negative) and the extra balance. Two currencies are never in one line.
 */
final readonly class BudgetLine
{
    public function __construct(
        public ?BudgetLineRef $ref,
        public string $name,
        public int $spent = 0,
        public int $monthly = 0,
        public int $carried = 0,
        public int $extra = 0,
    ) {}

    /** المتوفر = الشهري + المرحّل */
    public function available(): int
    {
        return $this->monthly + $this->carried;
    }

    /** المتبقي = المتوفر + الإضافي − المصروف; negative when more was spent than there was. */
    public function remaining(): int
    {
        return $this->available() + $this->extra - $this->spent;
    }

    public function isEmpty(): bool
    {
        return $this->spent === 0 && $this->monthly === 0 && $this->carried === 0 && $this->extra === 0;
    }

    /** @return array{spent: string, monthly: string, carried: string, available: string, extra: string, remaining: string} */
    public function decimals(): array
    {
        return [
            'spent' => MinorUnits::toDecimal($this->spent),
            'monthly' => MinorUnits::toDecimal($this->monthly),
            'carried' => MinorUnits::toDecimal($this->carried),
            'available' => MinorUnits::toDecimal($this->available()),
            'extra' => MinorUnits::toDecimal($this->extra),
            'remaining' => MinorUnits::toDecimal($this->remaining()),
        ];
    }

    /** @param  list<BudgetLine>  $lines */
    public static function total(string $name, array $lines): self
    {
        return new self(
            null,
            $name,
            array_sum(array_map(fn (self $line): int => $line->spent, $lines)),
            array_sum(array_map(fn (self $line): int => $line->monthly, $lines)),
            array_sum(array_map(fn (self $line): int => $line->carried, $lines)),
            array_sum(array_map(fn (self $line): int => $line->extra, $lines)),
        );
    }
}

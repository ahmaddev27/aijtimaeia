<?php

namespace App\Services\Budgets;

use App\Support\BusinessTime;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** One calendar month of the budget, read in the business zone: its first day and its UTC bounds. */
final readonly class BudgetMonth
{
    public const NAMES = [
        1 => 'يناير', 2 => 'فبراير', 3 => 'مارس', 4 => 'أبريل', 5 => 'مايو', 6 => 'يونيو',
        7 => 'يوليو', 8 => 'أغسطس', 9 => 'سبتمبر', 10 => 'أكتوبر', 11 => 'نوفمبر', 12 => 'ديسمبر',
    ];

    public function __construct(public int $year, public int $month)
    {
        ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) && throw new InvalidArgumentException('Not a budget month.');
    }

    public static function current(): self
    {
        return new self(BusinessTime::year(), BusinessTime::month());
    }

    /** The month of a `Y-m-d` date. */
    public static function ofDate(string $date): self
    {
        $day = CarbonImmutable::parse($date);

        return new self($day->year, $day->month);
    }

    /** The first day, `Y-m-01`: the value stored in `budget_month`. */
    public function startDate(): string
    {
        return sprintf('%04d-%02d-01', $this->year, $this->month);
    }

    /** The last day, `Y-m-d`. */
    public function endDate(): string
    {
        return CarbonImmutable::parse($this->startDate())->endOfMonth()->toDateString();
    }

    /** First instant of the month in the business zone, as UTC. */
    public function startUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startDate(), BusinessTime::zone())->startOfDay()->utc();
    }

    /** Exclusive end: the first instant of the next month in the business zone, as UTC. */
    public function endUtc(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startDate(), BusinessTime::zone())->addMonthNoOverflow()->startOfMonth()->startOfDay()->utc();
    }

    public function name(): string
    {
        return self::NAMES[$this->month];
    }

    /** @return array{year: int, month: int} */
    public function toArray(): array
    {
        return ['year' => $this->year, 'month' => $this->month];
    }
}

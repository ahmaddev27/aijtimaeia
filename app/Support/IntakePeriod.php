<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The month a quota and its tickets belong to: the first day of the month in business time, stored in a DATE column.
 * The screens exchange it as `YYYY-MM`.
 */
final class IntakePeriod
{
    /** How many months ahead a quota may be planned. */
    public const MAX_MONTHS_AHEAD = 12;

    public static function current(): CarbonImmutable
    {
        return BusinessTime::now()->startOfMonth()->startOfDay();
    }

    /** @param  string  $month  `YYYY-MM` */
    public static function fromMonth(string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month, BusinessTime::zone())->startOfMonth();
    }

    public static function toMonth(CarbonInterface $period): string
    {
        return $period->format('Y-m');
    }

    /** The DATE value stored and compared in queries. */
    public static function toDate(CarbonInterface $period): string
    {
        return $period->format('Y-m-01');
    }

    /** A month that may still get a quota and tickets: this month up to a year ahead. */
    public static function isPlannable(CarbonInterface $period): bool
    {
        $start = self::current();

        return $period->greaterThanOrEqualTo($start)
            && $period->lessThanOrEqualTo($start->addMonths(self::MAX_MONTHS_AHEAD));
    }
}

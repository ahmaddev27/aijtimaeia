<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Business "now" in the display time zone (config app.business_timezone).
 *
 * Storage stays in UTC; "today", the month and the year of letters and reports
 * are computed here so a record created at 22:30 UTC already belongs to the
 * next day in Gaza.
 */
final class BusinessTime
{
    public static function zone(): string
    {
        return config('app.business_timezone');
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    public static function today(): CarbonImmutable
    {
        return self::now()->startOfDay();
    }

    public static function month(): int
    {
        return self::now()->month;
    }

    public static function year(): int
    {
        return self::now()->year;
    }

    /** 00:00 of the given `Y-m-d` day in the business zone, as a UTC instant. */
    public static function startOfDayUtc(string $date): CarbonImmutable
    {
        return self::day($date)->utc();
    }

    /** 00:00 of the day after the given `Y-m-d` day in the business zone (a DST day is not 24 hours), as a UTC instant. */
    public static function startOfNextDayUtc(string $date): CarbonImmutable
    {
        return self::day($date)->addDay()->startOfDay()->utc();
    }

    /** @throws InvalidArgumentException when the text is not a `Y-m-d` day: callers validate it first */
    private static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, self::zone())
            ?: throw new InvalidArgumentException('Not a Y-m-d day: '.$date);
    }

    public static function fromUtc(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::zone());
    }
}

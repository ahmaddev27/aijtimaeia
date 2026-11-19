<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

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

    public static function fromUtc(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(self::zone());
    }
}

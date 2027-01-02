<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Business "now" in the display time zone (config app.business_timezone).
 *
 * Storage stays in UTC; "today", the month and the year of letters and reports
 * are computed here so a record created at 22:30 UTC already belongs to the
 * next day in the business zone.
 */
final class BusinessTime
{
    public static function zone(): string
    {
        return config('app.business_timezone');
    }

    /**
     * Fails loudly when the zone is missing or is not an IANA identifier, so a misconfigured server never falls back to
     * another zone and shifts every "today", month and letter year. The message never names a zone.
     *
     * @throws InvalidArgumentException
     */
    public static function assertConfigured(): void
    {
        $zone = config('app.business_timezone');

        if (! is_string($zone) || $zone === '' || ! in_array($zone, DateTimeZone::listIdentifiers(), true)) {
            throw new InvalidArgumentException('APP_BUSINESS_TIMEZONE must be set to a valid IANA time zone identifier.');
        }
    }

    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(self::zone());
    }

    /** The stamp of a downloaded file's name (`20261224-103000`), in business time like every date the UI shows. */
    public static function fileStamp(): string
    {
        return self::now()->format('Ymd-His');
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

    /**
     * The moment stored for a day that was picked without an hour: 12:00 of the day in the business zone, so its month is
     * the chosen one whatever the zone offset, and never after now, so a payment entered this morning is not in the future.
     */
    public static function middayOrNow(string $date): CarbonImmutable
    {
        return self::day($date)->setTime(12, 0)->utc()->min(CarbonImmutable::now('UTC')->startOfSecond());
    }

    /** The moment of a picked day: today (or none) keeps the present moment, another day gets its midday. */
    public static function momentOf(?string $date): CarbonImmutable
    {
        return $date === null || $date === self::today()->toDateString() ? CarbonImmutable::now() : self::middayOrNow($date);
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

<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Arabic day names and the dd-mm-yyyy date of the letter, in the business
 * time zone. A moment in UTC is converted first, so 22:30 UTC in
 * winter already reads as the next day.
 */
final class ArabicDate
{
    /** Indexed by Carbon dayOfWeek (0 = Sunday). */
    private const DAYS = [
        0 => 'الأحد', 1 => 'الاثنين', 2 => 'الثلاثاء', 3 => 'الأربعاء',
        4 => 'الخميس', 5 => 'الجمعة', 6 => 'السبت',
    ];

    public static function dayName(CarbonInterface $moment): string
    {
        return self::DAYS[BusinessTime::fromUtc($moment)->dayOfWeek];
    }

    public static function date(CarbonInterface $moment): string
    {
        return BusinessTime::fromUtc($moment)->format('d-m-Y');
    }

    /** Year first, as the office writes it on the individual correspondence. */
    public static function yearFirst(CarbonInterface $moment): string
    {
        return BusinessTime::fromUtc($moment)->format('Y-m-d');
    }
}

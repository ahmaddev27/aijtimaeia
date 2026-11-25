<?php

namespace App\Support;

/**
 * What a user types to find a study: «15» (the current business year) or «15/2026». Arabic-Indic and Persian digits
 * are accepted. Anything else is not an outgoing number: parse() returns null and the caller shows "not found".
 */
final readonly class OutgoingNumberInput
{
    private const MAX_NUMBER = 4294967295; // unsigned int column

    private const MIN_YEAR = 1000;

    private const MAX_YEAR = 65535; // unsigned smallint column

    private function __construct(public int $number, public int $year) {}

    public static function parse(?string $input, ?int $currentYear = null): ?self
    {
        $text = NumericText::sanitize((string) $input);

        if (preg_match('#^(\d{1,10})(?:/(\d{4}))?$#', $text, $parts) !== 1) {
            return null;
        }

        $number = (int) $parts[1];
        $year = isset($parts[2]) ? (int) $parts[2] : ($currentYear ?? BusinessTime::year());

        return self::inRange($number, $year) ? new self($number, $year) : null;
    }

    /** The label shown everywhere: number, a slash, year. */
    public static function label(int $number, int $year): string
    {
        return $number.'/'.$year;
    }

    private static function inRange(int $number, int $year): bool
    {
        return $number >= 1 && $number <= self::MAX_NUMBER && $year >= self::MIN_YEAR && $year <= self::MAX_YEAR;
    }
}

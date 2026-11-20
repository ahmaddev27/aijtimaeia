<?php

namespace App\Support;

use App\Enums\IdStatus;

/**
 * Cleans and validates nine digit national ids. See docs/DATA_MODEL.md section 5.3.
 */
final class NationalId
{
    private const RAW_LIMIT = 40;

    public static function inspect(mixed $value): NationalIdResult
    {
        if (is_float($value) && ! self::isExactInteger($value)) {
            return self::invalid((string) $value);
        }

        $clean = self::clean($value);
        if ($clean === '') {
            return new NationalIdResult(null, IdStatus::Missing, null);
        }

        $digits = NumericText::toDigits($clean);

        return $digits === null ? self::invalid($clean) : self::classify($digits);
    }

    public static function hasValidChecksum(string $nineDigits): bool
    {
        if (preg_match('/^\d{9}$/', $nineDigits) !== 1) {
            return false;
        }

        $sum = 0;
        foreach (str_split($nineDigits) as $position => $digit) {
            $product = (int) $digit * ($position % 2 === 0 ? 1 : 2);
            $sum += $product > 9 ? $product - 9 : $product;
        }

        return $sum % 10 === 0;
    }

    private static function classify(string $digits): NationalIdResult
    {
        if (strlen($digits) !== 9 || count_chars($digits, 3) === $digits[0]) {
            return self::invalid($digits);
        }

        return self::hasValidChecksum($digits)
            ? new NationalIdResult($digits, IdStatus::Valid, null)
            : new NationalIdResult($digits, IdStatus::InvalidChecksum, $digits);
    }

    private static function invalid(string $clean): NationalIdResult
    {
        return new NationalIdResult(null, IdStatus::InvalidFormat, mb_substr($clean, 0, self::RAW_LIMIT));
    }

    private static function isExactInteger(float $value): bool
    {
        return is_finite($value) && floor($value) === $value && abs($value) < 1e15;
    }

    /** Empty string means "no value". Booleans and other types count as missing. */
    private static function clean(mixed $value): string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_float($value) => sprintf('%.0f', $value),
            is_string($value) => ltrim(NumericText::sanitize($value), "'+"),
            default => '',
        };
    }
}

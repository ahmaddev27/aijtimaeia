<?php

namespace App\Support;

/**
 * Money as whole minor units (cents) so a sum or a difference never touches a float. MySQL hands a decimal(12,2) sum
 * back as text with two digits; this reads it digit by digit and writes the result back the same way.
 */
final class MinorUnits
{
    public static function fromDecimal(string $amount): int
    {
        $negative = str_starts_with($amount, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($amount, '+-'), 2), 2, '');
        $minor = ((int) $whole) * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return $negative ? -$minor : $minor;
    }

    public static function toDecimal(int $minor): string
    {
        $absolute = abs($minor);

        return ($minor < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}

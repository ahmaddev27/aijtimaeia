<?php

namespace App\Support;

use InvalidArgumentException;

/** Sums amounts kept as decimal text through whole cents, so no float is ever involved. */
final class DecimalAmount
{
    /** @param  list<string>  $amounts  e.g. «100.50», «200», «0.5» (one currency only) */
    public static function sum(array $amounts): string
    {
        $cents = array_sum(array_map(self::toCents(...), $amounts));

        return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
    }

    public static function toCents(string $amount): int
    {
        if (preg_match('/^(\d+)(?:\.(\d{1,2})\d*)?$/', trim($amount), $parts) !== 1) {
            throw new InvalidArgumentException('The amount must be a non-negative decimal.');
        }

        return ((int) $parts[1]) * 100 + (int) str_pad($parts[2] ?? '0', 2, '0');
    }
}

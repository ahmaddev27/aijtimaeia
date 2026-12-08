<?php

namespace App\Support;

use App\Enums\Currency;

final class Money
{
    public const PLACEHOLDER = '—';

    /** One currency per figure, never summed: «150 شيكل». The dash stands in for a missing figure. */
    public static function format(string|int|float|null $amount, ?Currency $currency): string
    {
        if ($amount === null || $amount === '' || $currency === null) {
            return self::PLACEHOLDER;
        }

        $text = (string) $amount;
        $trimmed = str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;

        return $trimmed.' '.$currency->label();
    }

    /** Like format(), but a fraction keeps two decimals: «100.50 شيكل», never «100.5 شيكل»; a whole amount has none. */
    public static function exact(string $amount, Currency $currency): string
    {
        [$whole, $fraction] = array_pad(explode('.', trim($amount)), 2, '0');
        $cents = (int) str_pad(substr($fraction, 0, 2), 2, '0');

        return ($cents === 0 ? (string) (int) $whole : sprintf('%d.%02d', (int) $whole, $cents)).' '.$currency->label();
    }
}

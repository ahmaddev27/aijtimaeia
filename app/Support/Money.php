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
}

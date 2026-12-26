<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Family-member counts (1 to 99) written in Arabic words with the counted noun
 * «فرد» (masculine), e.g. «فرد واحد»، «فردان»، «ثلاثة أفراد»، «أحد عشر فرداً».
 *
 * The nominative form suits a stand-alone count; the genitive form suits the
 * sentence «أسرته مكونة من ...» where the number follows «من».
 *
 * `cardinal()` writes an amount (1 to 999,999,999) for a masculine counted noun such as «شيكل» or «دولار».
 */
final class ArabicNumberWords
{
    public const MIN = 1;

    public const MAX = 99;

    /** Units 3 to 10 take the feminine form with a masculine plural noun. */
    private const UNITS_3_TO_10 = [
        3 => 'ثلاثة', 4 => 'أربعة', 5 => 'خمسة', 6 => 'ستة',
        7 => 'سبعة', 8 => 'ثمانية', 9 => 'تسعة', 10 => 'عشرة',
    ];

    /** 11 to 19 (masculine noun): «أحد عشر» and «اثنا عشر» change with the case. */
    private const TEENS = [
        13 => 'ثلاثة عشر', 14 => 'أربعة عشر', 15 => 'خمسة عشر', 16 => 'ستة عشر',
        17 => 'سبعة عشر', 18 => 'ثمانية عشر', 19 => 'تسعة عشر',
    ];

    /** Units used before «و» in 21 to 99: «أحد وعشرون»، «اثنان وعشرون». */
    private const UNITS_BEFORE_TENS = [
        1 => 'أحد', 3 => 'ثلاثة', 4 => 'أربعة', 5 => 'خمسة',
        6 => 'ستة', 7 => 'سبعة', 8 => 'ثمانية', 9 => 'تسعة',
    ];

    private const TENS_STEMS = [
        2 => 'عشر', 3 => 'ثلاث', 4 => 'أربع', 5 => 'خمس',
        6 => 'ست', 7 => 'سبع', 8 => 'ثمان', 9 => 'تسع',
    ];

    public const CARDINAL_MAX = 999_999_999;

    private const ONES = [
        1 => 'واحد', 2 => 'اثنان', 3 => 'ثلاثة', 4 => 'أربعة', 5 => 'خمسة', 6 => 'ستة',
        7 => 'سبعة', 8 => 'ثمانية', 9 => 'تسعة', 10 => 'عشرة', 11 => 'أحد عشر', 12 => 'اثنا عشر',
    ];

    private const TENS_WORDS = [
        2 => 'عشرون', 3 => 'ثلاثون', 4 => 'أربعون', 5 => 'خمسون', 6 => 'ستون', 7 => 'سبعون', 8 => 'ثمانون', 9 => 'تسعون',
    ];

    private const HUNDREDS_WORDS = [
        1 => 'مائة', 2 => 'مائتان', 3 => 'ثلاثمائة', 4 => 'أربعمائة', 5 => 'خمسمائة',
        6 => 'ستمائة', 7 => 'سبعمائة', 8 => 'ثمانمائة', 9 => 'تسعمائة',
    ];

    /** Singular, dual and plural of the two scales above 999. */
    private const SCALES = [
        1_000_000 => ['مليون', 'مليونان', 'ملايين'],
        1_000 => ['ألف', 'ألفان', 'آلاف'],
    ];

    /** A whole amount in words, e.g. 350 gives «ثلاثمائة وخمسون» and 2000 gives «ألفان». */
    public static function cardinal(int $number): string
    {
        if ($number < 0 || $number > self::CARDINAL_MAX) {
            throw new InvalidArgumentException('The amount must be between 0 and 999,999,999.');
        }

        if ($number === 0) {
            return 'صفر';
        }

        $parts = [];
        foreach (self::SCALES as $size => $forms) {
            $count = intdiv($number, $size);
            $number %= $size;
            if ($count > 0) {
                $parts[] = self::scaled($count, $forms);
            }
        }
        if ($number > 0) {
            $parts[] = self::belowThousand($number);
        }

        return implode(' و', $parts);
    }

    /** @param  array{0: string, 1: string, 2: string}  $forms */
    private static function scaled(int $count, array $forms): string
    {
        $tail = $count % 100;

        return match (true) {
            $count === 1 => $forms[0],
            $count === 2 => $forms[1],
            // 200 thousand: the dual loses its «ن» before the counted noun.
            $count === 200 => 'مائتا '.$forms[0],
            $tail >= 3 && $tail <= 10 => self::belowThousand($count).' '.$forms[2],
            $tail >= 11 => self::belowThousand($count).' '.$forms[0].'اً',
            // One and two are never a number before their noun: they are said as a second noun after the hundreds.
            $tail === 1 || $tail === 2 => self::scaled($count - $tail, $forms).' و'.$forms[$tail - 1],
            default => self::belowThousand($count).' '.$forms[0],
        };
    }

    private static function belowThousand(int $number): string
    {
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;
        $parts = array_filter([
            $hundreds > 0 ? self::HUNDREDS_WORDS[$hundreds] : null,
            $rest > 0 ? self::belowHundred($rest) : null,
        ]);

        return implode(' و', $parts);
    }

    private static function belowHundred(int $number): string
    {
        if ($number <= 12) {
            return self::ONES[$number];
        }
        if ($number <= 19) {
            return self::TEENS[$number];
        }
        $units = $number % 10;
        $tens = self::TENS_WORDS[intdiv($number, 10)];

        return $units === 0 ? $tens : self::ONES[$units].' و'.$tens;
    }

    /** The count with its counted noun, e.g. «خمسة أفراد». */
    public static function members(int $count, bool $genitive = false): string
    {
        if ($count < self::MIN || $count > self::MAX) {
            throw new InvalidArgumentException('Family member count must be between 1 and 99.');
        }

        return match (true) {
            $count === 1 => 'فرد واحد',
            $count === 2 => $genitive ? 'فردين' : 'فردان',
            $count <= 10 => self::UNITS_3_TO_10[$count].' أفراد',
            default => self::compound($count, $genitive).' فرداً',
        };
    }

    private static function compound(int $count, bool $genitive): string
    {
        if ($count <= 19) {
            return self::teen($count, $genitive);
        }
        $units = $count % 10;
        $tens = self::tens(intdiv($count, 10), $genitive);
        if ($units === 0) {
            return $tens;
        }

        return self::unitBeforeTens($units, $genitive).' و'.$tens;
    }

    private static function teen(int $count, bool $genitive): string
    {
        return match ($count) {
            11 => 'أحد عشر',
            12 => $genitive ? 'اثني عشر' : 'اثنا عشر',
            default => self::TEENS[$count],
        };
    }

    private static function unitBeforeTens(int $units, bool $genitive): string
    {
        if ($units === 2) {
            return $genitive ? 'اثنين' : 'اثنان';
        }

        return self::UNITS_BEFORE_TENS[$units];
    }

    private static function tens(int $digit, bool $genitive): string
    {
        $stem = self::TENS_STEMS[$digit];
        $suffix = $genitive ? 'ين' : 'ون';

        return ($digit === 2 ? 'عشر' : $stem).$suffix;
    }
}

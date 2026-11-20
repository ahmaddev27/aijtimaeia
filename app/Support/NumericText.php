<?php

namespace App\Support;

/**
 * Shared cleaning for spreadsheet text (names, ids, phones): hidden characters,
 * Arabic digits and unpacking "12.0" and full-precision scientific notation.
 */
final class NumericText
{
    /** Invisible and bidi control characters (docs/DATA_MODEL.md 5.1 step 3). */
    public const HIDDEN = '/[\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2064}\x{2066}-\x{2069}\x{FEFF}\x{00AD}\x{061C}\x{180E}]/u';

    /** Arabic-Indic and Persian digits mapped to western digits. */
    public const DIGITS = [
        '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
        '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
        '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
        '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
    ];

    /** NFKC, hidden characters removed, western digits. Whitespace handling stays with the caller. */
    public static function prepare(string $text): string
    {
        $normalized = \Normalizer::normalize($text, \Normalizer::FORM_KC);
        $text = (string) preg_replace(self::HIDDEN, '', $normalized === false ? $text : $normalized);

        return strtr($text, self::DIGITS);
    }

    /** Like prepare() but with every whitespace character removed. */
    public static function sanitize(string $text): string
    {
        return (string) preg_replace('/\s+/u', '', self::prepare($text));
    }

    /** Digits only, or null when the text is not a plain, precision-safe number. */
    public static function toDigits(string $text): ?string
    {
        if (preg_match('/^(\d+)(?:\.(\d+))?[eE]\+?(\d+)$/', $text, $m) === 1) {
            $fraction = $m[2];

            return strlen($fraction) === (int) $m[3] ? $m[1].$fraction : null;
        }
        if (preg_match('/^(\d+)\.0+$/', $text, $m) === 1) {
            return $m[1];
        }

        return preg_match('/^\d+$/', $text) === 1 ? $text : null;
    }
}

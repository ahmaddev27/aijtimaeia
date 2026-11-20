<?php

namespace App\Support;

/**
 * Pure Arabic text normalisation. See docs/DATA_MODEL.md sections 5.1 and 5.2.
 */
final class ArabicNormalizer
{
    /** Harakat, Quranic marks (5.1 step 4) and tatweel (step 5). */
    private const MARKS = '/[\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06DC}\x{06DF}-\x{06E4}\x{06E7}\x{06E8}\x{06EA}-\x{06ED}\x{0640}]/u';

    private const PERSIAN = ['ی' => 'ي', 'ک' => 'ك'];

    private const LETTERS = [
        'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
        'ة' => 'ه', 'ى' => 'ي', 'ؤ' => 'و', 'ئ' => 'ي', 'ء' => '',
    ] + self::PERSIAN;

    public static function forSearch(mixed $text): string
    {
        $value = self::toText($text);
        if ($value === '') {
            return '';
        }

        $value = self::strip(self::normalizeForm($value, \Normalizer::FORM_KC));
        $value = mb_strtolower(strtr(strtr($value, self::LETTERS), NumericText::DIGITS));
        $value = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $value);

        return self::mergePrefixes(self::collapse($value));
    }

    public static function forDisplay(mixed $text): string
    {
        $value = self::toText($text);
        if ($value === '') {
            return '';
        }

        $value = self::strip(self::normalizeForm($value, \Normalizer::FORM_C));

        return self::collapse(strtr($value, self::PERSIAN + NumericText::DIGITS));
    }

    private static function toText(mixed $text): string
    {
        return is_string($text) || is_int($text) || is_float($text) ? (string) $text : '';
    }

    private static function normalizeForm(string $value, int $form): string
    {
        $normalized = \Normalizer::normalize($value, $form);

        return $normalized === false ? $value : $normalized;
    }

    /** Hidden characters out, Unicode spaces to a plain space, marks and tatweel out. */
    private static function strip(string $value): string
    {
        $value = (string) preg_replace(NumericText::HIDDEN, '', $value);
        $value = (string) preg_replace('/[\p{Zs}\x{2028}\x{2029}]/u', ' ', $value);

        return (string) preg_replace(self::MARKS, '', $value);
    }

    private static function collapse(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /** "عبد ال…" first, then "ابو": the order is mandatory (5.1 steps 11-13). */
    private static function mergePrefixes(string $value): string
    {
        $words = $value === '' ? [] : explode(' ', $value);
        $words = self::mergeWhen($words, 'عبد', fn (string $next) => str_starts_with($next, 'ال') && mb_strlen($next) > 2);

        return implode(' ', self::mergeWhen($words, 'ابو', fn () => true));
    }

    /**
     * @param  list<string>  $words
     * @param  callable(string): bool  $accepts
     * @return list<string>
     */
    private static function mergeWhen(array $words, string $head, callable $accepts): array
    {
        $out = [];
        $count = count($words);
        for ($i = 0; $i < $count; $i++) {
            $merge = $words[$i] === $head && isset($words[$i + 1]) && $accepts($words[$i + 1]);
            $out[] = $merge ? $words[$i].$words[++$i] : $words[$i];
        }

        return $out;
    }
}

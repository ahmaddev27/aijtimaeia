<?php

namespace App\Support;

/**
 * Normalises Palestinian mobile numbers to 05XXXXXXXX. See docs/DATA_MODEL.md section 5.4.
 */
final class PhoneNormalizer
{
    public static function normalize(mixed $value): ?string
    {
        return self::extract($value, 1)[0] ?? null;
    }

    /** @return list<string> */
    public static function extract(mixed $value, int $max = 2): array
    {
        $text = self::toText($value);
        if ($text === null || $max < 1 || self::hasLetters($text)) {
            return [];
        }

        $found = [];
        foreach (preg_split('#[/\\\\,;،|\r\n]+#u', $text) ?: [] as $candidate) {
            $phone = self::candidate($candidate);
            if ($phone !== null && ! in_array($phone, $found, true)) {
                $found[] = $phone;
            }
        }

        return array_slice($found, 0, $max);
    }

    private static function toText(mixed $value): ?string
    {
        return match (true) {
            is_int($value) => (string) $value,
            is_float($value) => is_finite($value) && floor($value) === $value ? sprintf('%.0f', $value) : null,
            is_string($value) => trim(NumericText::prepare($value)),
            default => null,
        };
    }

    /** The exponent marker of scientific notation is not a letter here. */
    private static function hasLetters(string $text): bool
    {
        $withoutExponent = (string) preg_replace('/(?<=\d)[eE](?=\+?\d)/', '', $text);

        return preg_match('/\p{L}/u', $withoutExponent) === 1;
    }

    private static function candidate(string $candidate): ?string
    {
        $text = (string) preg_replace('/\s+/u', '', $candidate);
        $text = (string) preg_replace(['/^\+/', '/^00(?=97[02])/'], '', $text);
        $digits = NumericText::toDigits($text) ?? NumericText::toDigits((string) preg_replace('/[\-.()]/', '', $text));

        return $digits === null ? null : self::local(self::stripCountryCode($digits));
    }

    /** "970" or "972" in front of 5XXXXXXXX, optionally with the trunk zero: +970 (0)5... */
    private static function stripCountryCode(string $digits): string
    {
        return preg_match('/^97[02](0?5\d{8})$/', $digits, $m) === 1 ? $m[1] : $digits;
    }

    private static function local(string $digits): ?string
    {
        $phone = match (true) {
            preg_match('/^05\d{8}$/', $digits) === 1 => $digits,
            preg_match('/^5\d{8}$/', $digits) === 1 => '0'.$digits,
            default => null,
        };

        return $phone === null || preg_match('/^05(\d)\1{7}$/', $phone) === 1 ? null : $phone;
    }
}

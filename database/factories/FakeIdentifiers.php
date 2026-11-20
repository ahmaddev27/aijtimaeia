<?php

namespace Database\Factories;

/**
 * Builds fake identifiers at runtime so no literal ID or phone is ever committed.
 */
final class FakeIdentifiers
{
    /** Same weighting as docs/DATA_MODEL.md 5.3: 1,2,1,2... from the left, products above 9 lose 9. */
    public static function nationalId(): string
    {
        $digits = '';
        for ($i = 0; $i < 8; $i++) {
            $digits .= random_int(0, 9);
        }

        return $digits.self::checkDigit($digits);
    }

    public static function invalidChecksumNationalId(): string
    {
        $valid = self::nationalId();
        $last = ((int) $valid[8] + 1) % 10;

        return substr($valid, 0, 8).$last;
    }

    public static function phone(): string
    {
        return '05'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private static function checkDigit(string $firstEight): int
    {
        $sum = 0;
        foreach (str_split($firstEight) as $position => $digit) {
            $product = (int) $digit * ($position % 2 === 0 ? 1 : 2);
            $sum += $product > 9 ? $product - 9 : $product;
        }

        return (10 - $sum % 10) % 10;
    }
}

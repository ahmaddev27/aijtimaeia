<?php

namespace App\Support;

/**
 * Generates the one-time password an admin hands to a user. It satisfies the
 * password policy (SRS A30: 10+ characters, letters and digits) and avoids
 * look-alike characters so it can be read out or typed without mistakes.
 */
final class TemporaryPassword
{
    private const LETTERS = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ';

    private const DIGITS = '23456789';

    public const LENGTH = 12;

    public static function generate(): string
    {
        $digitCount = 4;
        $characters = [
            ...self::pick(self::LETTERS, self::LENGTH - $digitCount),
            ...self::pick(self::DIGITS, $digitCount),
        ];

        return implode('', self::shuffle($characters));
    }

    /**
     * @return list<string>
     */
    private static function pick(string $alphabet, int $count): array
    {
        $picked = [];

        for ($i = 0; $i < $count; $i++) {
            $picked[] = $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $picked;
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private static function shuffle(array $items): array
    {
        for ($i = count($items) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }

        return $items;
    }
}

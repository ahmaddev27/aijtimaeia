<?php

namespace Tests\Support;

use App\Support\NationalId;

/**
 * Builds fake national ids at runtime so no literal id is ever committed.
 */
final class FakeNationalId
{
    /** Nine digits whose check digit is correct, or deliberately wrong when $valid is false. */
    public static function withChecksum(bool $valid = true): string
    {
        $digits = '';
        for ($i = 0; $i < 8; $i++) {
            $digits .= random_int(0, 9);
        }

        do {
            $id = $digits.random_int(0, 9);
        } while (NationalId::hasValidChecksum($id) !== $valid || count_chars($id, 3) === $id[0]);

        return $id;
    }
}

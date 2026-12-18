<?php

namespace Tests\Support;

use App\Support\NationalId;

/**
 * Builds fake national ids at runtime so no literal id is ever committed.
 */
final class FakeNationalId
{
    /**
     * Ids already handed out in this process. National ids are unique keys, so a repeat in a bulk insert of a few
     * hundred rows failed a test now and then.
     *
     * @var array<string, true>
     */
    private static array $issued = [];

    /**
     * Nine digits whose check digit is correct, or deliberately wrong when $valid is false. Never the same twice.
     * Never starts with 05: a query that starts like a mobile number is searched as a phone, so no prefix of a fake id may take that shape.
     */
    public static function withChecksum(bool $valid = true): string
    {
        do {
            $id = '';
            for ($i = 0; $i < 9; $i++) {
                $id .= random_int(0, 9);
            }
        } while (
            NationalId::hasValidChecksum($id) !== $valid
            || count_chars($id, 3) === $id[0]
            || str_starts_with($id, '05')
            || isset(self::$issued[$id])
        );

        self::$issued[$id] = true;

        return $id;
    }
}

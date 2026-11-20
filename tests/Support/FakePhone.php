<?php

namespace Tests\Support;

/**
 * Builds fake local mobile numbers at runtime so no literal phone is ever committed.
 */
final class FakePhone
{
    public static function local(): string
    {
        return '05'.random_int(1, 9).str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);
    }
}

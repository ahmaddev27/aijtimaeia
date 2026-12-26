<?php

namespace App\Services\SheetCheck;

use RuntimeException;

/** A problem with the file as a whole; the message is Arabic, fixed, and never holds a cell value. */
final class SheetCheckException extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self((string) __('sheet_check.errors.unreadable'));
    }

    public static function empty(): self
    {
        return new self((string) __('sheet_check.errors.empty'));
    }

    public static function tooManyRows(): self
    {
        return new self((string) __('sheet_check.errors.too_many_rows', ['max' => SheetFile::MAX_PEOPLE]));
    }

    public static function changed(): self
    {
        return new self((string) __('sheet_check.errors.changed'));
    }
}

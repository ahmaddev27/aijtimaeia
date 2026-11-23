<?php

namespace App\Exceptions;

use RuntimeException;

/** An export was refused by the concurrency limit (FR-EXP-04). The message is the Arabic text shown to the user. */
class ExportLimitReached extends RuntimeException
{
    public const USER_BUSY = 'user_busy';

    public const SYSTEM_BUSY = 'system_busy';

    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function userBusy(): self
    {
        return new self(self::USER_BUSY, __('export.errors.user_busy'));
    }

    public static function systemBusy(): self
    {
        return new self(self::SYSTEM_BUSY, __('export.errors.system_busy'));
    }
}

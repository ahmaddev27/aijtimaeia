<?php

namespace App\Exceptions;

use RuntimeException;

class LastSuperAdminException extends RuntimeException
{
    public static function make(): self
    {
        return new self('لا يمكن تعطيل آخر سوبر أدمن أو سحب صفته منه.');
    }
}

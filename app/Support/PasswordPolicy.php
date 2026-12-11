<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/**
 * The one password rule for every path that sets a password (SRS A30): 10 to 128 characters with letters and digits,
 * and not found in a known leak. Registered as `Password::defaults()`, so a form asks for `Password::default()`.
 */
final class PasswordPolicy
{
    public const MIN = 10;

    public const MAX = 128;

    public static function rule(): Password
    {
        $rule = Password::min(self::MIN)->max(self::MAX)->letters()->numbers();

        return config('auth.password_breach_check') ? $rule->uncompromised() : $rule;
    }
}

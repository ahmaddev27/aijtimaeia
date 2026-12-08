<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/**
 * Which panel an account signs in to. A governorate account (one per governorate) lives in its own portal and
 * follows only the public-link member requests of its governorate; a staff account is a user of the main panel.
 */
enum AccountType: string implements HasArabicLabel
{
    case Staff = 'staff';
    case Governorate = 'governorate';

    public function label(): string
    {
        return match ($this) {
            self::Staff => 'مستخدم اللوحة الرئيسية',
            self::Governorate => 'حساب محافظة',
        };
    }
}

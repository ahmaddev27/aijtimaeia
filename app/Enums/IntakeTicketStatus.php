<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The stored state of an intake ticket. Expiry is not stored: see IntakeTicketDisplayStatus. */
enum IntakeTicketStatus: string implements HasArabicLabel
{
    case Active = 'active';
    case Used = 'used';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'فعّالة',
            self::Used => 'مستعملة',
            self::Revoked => 'ملغاة',
        };
    }
}

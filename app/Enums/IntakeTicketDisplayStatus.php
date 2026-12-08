<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;
use Carbon\CarbonInterface;

/** What the admin sees and filters by: the stored status, with an active ticket past its date shown as expired. */
enum IntakeTicketDisplayStatus: string implements HasArabicLabel
{
    case Active = 'active';
    case Expired = 'expired';
    case Used = 'used';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'فعّالة',
            self::Expired => 'منتهية',
            self::Used => 'مستعملة',
            self::Revoked => 'ملغاة',
        };
    }

    public static function of(IntakeTicketStatus $status, CarbonInterface $expiresAt, CarbonInterface $now): self
    {
        return match ($status) {
            IntakeTicketStatus::Used => self::Used,
            IntakeTicketStatus::Revoked => self::Revoked,
            IntakeTicketStatus::Active => $expiresAt->greaterThan($now) ? self::Active : self::Expired,
        };
    }
}

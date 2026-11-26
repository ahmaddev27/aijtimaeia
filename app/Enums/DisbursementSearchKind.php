<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the approval-screen search box was understood as. */
enum DisbursementSearchKind: string implements HasArabicLabel
{
    case None = 'none';
    case OutgoingNumber = 'outgoing_number';
    case NationalId = 'national_id';
    case Name = 'name';
    case Invalid = 'invalid';

    public function label(): string
    {
        return match ($this) {
            self::None => 'بلا بحث',
            self::OutgoingNumber => 'رقم الصادر',
            self::NationalId => 'رقم الهوية',
            self::Name => 'الاسم',
            self::Invalid => 'إدخال غير صالح',
        };
    }

    public function searchesPersons(): bool
    {
        return $this === self::NationalId || $this === self::Name;
    }
}

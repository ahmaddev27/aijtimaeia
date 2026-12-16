<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the single search box was understood as (docs/DATA_MODEL.md 7.4). */
enum SearchType: string implements HasArabicLabel
{
    case None = 'none';
    case NationalId = 'national_id';
    case PhoneFull = 'phone_full';
    case PhonePrefix = 'phone_prefix';
    case Name = 'name';
    case IdPrefix = 'id_prefix';
    case NumberTooShort = 'number_too_short';
    case InvalidNumber = 'invalid_number';
    case NameTooShort = 'name_too_short';

    public function label(): string
    {
        return match ($this) {
            self::None => 'بلا بحث',
            self::NationalId => 'رقم الهوية',
            self::PhoneFull => 'رقم الجوال',
            self::PhonePrefix => 'بداية رقم الجوال',
            self::Name => 'الاسم',
            self::IdPrefix => 'بداية رقم الهوية',
            self::NumberTooShort => 'أرقام قليلة',
            self::InvalidNumber => 'أرقام غير صالحة',
            self::NameTooShort => 'اسم قصير',
        };
    }

    public function isRejected(): bool
    {
        return $this === self::InvalidNumber || $this === self::NameTooShort;
    }
}

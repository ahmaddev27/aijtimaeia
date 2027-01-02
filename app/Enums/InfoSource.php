<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Who filled the data of a martyr. */
enum InfoSource: string implements HasArabicLabel
{
    case Family = 'family';
    case Relative = 'relative';
    case Official = 'official';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Family => 'أحد أفراد الأسرة',
            self::Relative => 'قريب',
            self::Official => 'مسؤول تنظيمي',
            self::Other => 'مصدر آخر',
        };
    }
}

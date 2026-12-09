<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How a member request reached the governorate's list: the public link, or added by the governorate itself (#263). */
enum MemberRequestSource: string implements HasArabicLabel
{
    case Link = 'link';
    case Manual = 'manual';
    case Import = 'import';

    public function label(): string
    {
        return match ($this) {
            self::Link => 'رابط الطلب',
            self::Manual => 'إضافة يدوية',
            self::Import => 'استيراد إكسل',
        };
    }
}

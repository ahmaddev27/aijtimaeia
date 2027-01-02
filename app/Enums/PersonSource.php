<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How a person entered the structure. `Social`: with a case, for someone who was outside it (owner, 2027-01-02). */
enum PersonSource: string implements HasArabicLabel
{
    case Import = 'import';
    case Manual = 'manual';
    case Social = 'social';

    public function label(): string
    {
        return match ($this) {
            self::Import => 'استيراد',
            self::Manual => 'يدوي',
            self::Social => 'حالة اجتماعية',
        };
    }
}

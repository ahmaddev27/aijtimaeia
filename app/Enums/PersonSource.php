<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum PersonSource: string implements HasArabicLabel
{
    case Import = 'import';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Import => 'استيراد',
            self::Manual => 'يدوي',
        };
    }
}

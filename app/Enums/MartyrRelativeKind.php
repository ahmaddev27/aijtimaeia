<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The two kinds of relatives a martyr record keeps. */
enum MartyrRelativeKind: string implements HasArabicLabel
{
    case Spouse = 'spouse';
    case Child = 'child';

    public function label(): string
    {
        return match ($this) {
            self::Spouse => 'زوج/ة',
            self::Child => 'ابن/ة',
        };
    }
}

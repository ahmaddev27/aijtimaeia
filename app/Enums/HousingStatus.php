<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Where a martyr's family lives now. */
enum HousingStatus: string implements HasArabicLabel
{
    case Resident = 'resident';
    case Displaced = 'displaced';

    public function label(): string
    {
        return match ($this) {
            self::Resident => 'إقامة',
            self::Displaced => 'نزوح',
        };
    }
}

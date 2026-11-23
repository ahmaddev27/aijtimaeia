<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum Currency: string implements HasArabicLabel
{
    case Usd = 'USD';
    case Ils = 'ILS';

    public function label(): string
    {
        return match ($this) {
            self::Usd => 'دولار',
            self::Ils => 'شيكل',
        };
    }

    public function symbol(): string
    {
        return match ($this) {
            self::Usd => '$',
            self::Ils => '₪',
        };
    }
}

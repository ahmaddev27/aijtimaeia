<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum HousingType: string implements HasArabicLabel
{
    case Owned = 'owned';
    case Rented = 'rented';
    case DisplacedTent = 'displaced_tent';
    case DisplacedShelter = 'displaced_shelter';
    case HostedByRelatives = 'hosted_by_relatives';
    case Destroyed = 'destroyed';

    public function label(): string
    {
        return match ($this) {
            self::Owned => 'ملك',
            self::Rented => 'إيجار',
            self::DisplacedTent => 'نازح - خيمة',
            self::DisplacedShelter => 'نازح - مركز إيواء',
            self::HostedByRelatives => 'استضافة عند أقارب',
            self::Destroyed => 'بيت مدمّر',
        };
    }

    public function requiresRent(): bool
    {
        return $this === self::Rented;
    }
}

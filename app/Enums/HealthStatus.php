<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The health of a martyr's child. */
enum HealthStatus: string implements HasArabicLabel
{
    case Healthy = 'healthy';
    case Motor = 'motor';
    case Visual = 'visual';
    case Hearing = 'hearing';
    case Mental = 'mental';

    public function label(): string
    {
        return match ($this) {
            self::Healthy => 'معافى',
            self::Motor => 'إعاقة حركية',
            self::Visual => 'إعاقة بصرية',
            self::Hearing => 'إعاقة سمعية',
            self::Mental => 'إعاقة ذهنية',
        };
    }
}

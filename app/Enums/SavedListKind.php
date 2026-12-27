<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What a saved list is about. It never changes after the list is saved. */
enum SavedListKind: string implements HasArabicLabel
{
    case Martyrs = 'martyrs';
    case General = 'general';

    public function label(): string
    {
        return match ($this) {
            self::Martyrs => 'شهداء',
            self::General => 'عام',
        };
    }

    /** What the date column of such a list holds. */
    public function dateLabel(): string
    {
        return match ($this) {
            self::Martyrs => 'تاريخ الاستشهاد',
            self::General => 'التاريخ',
        };
    }
}

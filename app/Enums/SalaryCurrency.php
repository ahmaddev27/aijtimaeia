<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The currency of a salary. Separate from Currency, which drives the budgets and has no dinar. */
enum SalaryCurrency: string implements HasArabicLabel
{
    case Ils = 'ILS';
    case Jod = 'JOD';
    case Usd = 'USD';

    public function label(): string
    {
        return match ($this) {
            self::Ils => 'شيكل',
            self::Jod => 'دينار',
            self::Usd => 'دولار',
        };
    }
}

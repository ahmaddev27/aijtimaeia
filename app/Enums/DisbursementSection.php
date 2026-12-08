<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The two kinds of request the approval and disbursement screen works on; the choice comes before the search. */
enum DisbursementSection: string implements HasArabicLabel
{
    case Structure = 'structure';
    case External = 'external';

    public function label(): string
    {
        return match ($this) {
            self::Structure => 'الهيكل',
            self::External => 'حالات إنسانية',
        };
    }
}

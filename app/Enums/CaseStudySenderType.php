<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Who sends the case study: a committee from the lookup, or another party whose name is typed. */
enum CaseStudySenderType: string implements HasArabicLabel
{
    case Committee = 'committee';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Committee => 'لجنة',
            self::Other => 'أخرى',
        };
    }
}

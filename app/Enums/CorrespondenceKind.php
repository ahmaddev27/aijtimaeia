<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum CorrespondenceKind: string implements HasArabicLabel
{
    case Individual = 'individual';
    case Group = 'group';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'فردية',
            self::Group => 'جماعية',
        };
    }
}

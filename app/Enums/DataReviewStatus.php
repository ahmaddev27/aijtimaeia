<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum DataReviewStatus: string implements HasArabicLabel
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'مفتوحة',
            self::Resolved => 'تمت المعالجة',
            self::Dismissed => 'تم التجاهل',
        };
    }
}

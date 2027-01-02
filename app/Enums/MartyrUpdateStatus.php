<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The decision on the update a family sent. */
enum MartyrUpdateStatus: string implements HasArabicLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'قيد المراجعة',
            self::Approved => 'معتمد',
            self::Rejected => 'مرفوض',
        };
    }
}

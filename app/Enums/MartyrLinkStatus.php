<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Where the one update of a martyr stands: only an open record shows the public form. */
enum MartyrLinkStatus: string implements HasArabicLabel
{
    case Open = 'open';
    case Pending = 'pending';
    case Closed = 'closed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'بانتظار التحديث',
            self::Pending => 'قيد المراجعة',
            self::Closed => 'محدّث',
            self::Rejected => 'تحديث مرفوض',
        };
    }
}

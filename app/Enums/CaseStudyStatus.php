<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum CaseStudyStatus: string implements HasArabicLabel
{
    case Pending = 'pending';
    case Disbursed = 'disbursed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'قيد الانتظار',
            self::Disbursed => 'تم الصرف',
            self::Rejected => 'مرفوضة',
        };
    }
}

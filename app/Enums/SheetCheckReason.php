<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Why a row of the sheet has no recorded payment. The first case that fits is the reason. */
enum SheetCheckReason: string implements HasArabicLabel
{
    case Pending = 'pending';
    case Rejected = 'rejected';
    case NoStudy = 'no_study';
    case NearOnly = 'near_only';
    case NotRegistered = 'not_registered';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'دراسته لم تُصرف بعد',
            self::Rejected => 'دراسته مرفوضة',
            self::NoStudy => 'لا توجد له دراسة',
            self::NearOnly => 'الاسم غير مطابق، والأسماء القريبة لم تستلم',
            self::NotRegistered => 'غير موجود في السجل',
        };
    }
}

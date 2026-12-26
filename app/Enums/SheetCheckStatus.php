<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the sheet check says about one row. A row that is not safe to answer is «يحتاج تأكيد», never «لم يستلم». */
enum SheetCheckStatus: string implements HasArabicLabel
{
    case Received = 'received';
    case NotReceived = 'not_received';
    case Review = 'review';
    case NotFound = 'not_found';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'استلم',
            self::NotReceived => 'لم يستلم',
            self::Review => 'يحتاج تأكيد',
            self::NotFound => 'غير موجود',
        };
    }
}

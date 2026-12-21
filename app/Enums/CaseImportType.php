<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the studies of an Excel import are when they are written: waiting for the decision, or already disbursed. */
enum CaseImportType: string implements HasArabicLabel
{
    case Pending = 'pending';
    case Disbursed = 'disbursed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'غير مصروفة',
            self::Disbursed => 'تم الصرف',
        };
    }
}

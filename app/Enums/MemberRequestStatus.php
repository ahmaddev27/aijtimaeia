<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Where a request filed from the public link stands (FR-INT-09): the governorate review moves it out of pending. */
enum MemberRequestStatus: string implements HasArabicLabel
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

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

    /**
     * The status table of SRS section 7: a pending study is disbursed or rejected, and a disbursed or rejected one
     * can only go back to pending (the admin revert). Every other pair, including staying where it is, is refused.
     */
    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::Pending => $to === self::Disbursed || $to === self::Rejected,
            self::Disbursed, self::Rejected => $to === self::Pending,
        };
    }

    /** A pending and a disbursed study can be edited; a rejected one goes back to pending first (the admin revert). */
    public function isEditable(): bool
    {
        return $this !== self::Rejected;
    }
}

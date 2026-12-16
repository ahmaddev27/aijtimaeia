<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum ExternalCaseStatus: string implements HasArabicLabel
{
    case GovernorateApproved = 'governorate_approved';
    case InBatch = 'in_batch';
    case Disbursed = 'disbursed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::GovernorateApproved => 'معتمدة',
            self::InBatch => 'بالكشف',
            self::Disbursed => 'تم الصرف',
            self::Rejected => 'مرفوضة',
        };
    }

    /**
     * The status table: a case is approved from the moment it is created (no governorate decision any more), the
     * committee then disburses or rejects a case in a batch, and only the admin revert takes a disbursed or rejected
     * case back to the batch. Every other pair, including staying where it is, is refused.
     */
    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::GovernorateApproved => $to === self::InBatch,
            self::InBatch => $to === self::Disbursed || $to === self::Rejected,
            self::Disbursed, self::Rejected => $to === self::InBatch,
        };
    }
}

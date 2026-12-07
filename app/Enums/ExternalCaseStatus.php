<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum ExternalCaseStatus: string implements HasArabicLabel
{
    case PendingGovernorate = 'pending_governorate';
    case GovernorateApproved = 'governorate_approved';
    case GovernorateDeclined = 'governorate_declined';
    case InBatch = 'in_batch';
    case Disbursed = 'disbursed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::PendingGovernorate => 'بانتظار المحافظة',
            self::GovernorateApproved => 'معتمد من المحافظة',
            self::GovernorateDeclined => 'غير معتمد من المحافظة',
            self::InBatch => 'بالكشف',
            self::Disbursed => 'تم الصرف',
            self::Rejected => 'مرفوضة',
        };
    }

    /**
     * The status table of issue #204: the governorate decides, and may change its decision while the request is not
     * in a batch; the committee then disburses or rejects a request in a batch, and only the admin revert takes a
     * disbursed or rejected request back to the batch. Every other pair, including staying where it is, is refused.
     */
    public function canTransitionTo(self $to): bool
    {
        return match ($this) {
            self::PendingGovernorate => $to === self::GovernorateApproved || $to === self::GovernorateDeclined,
            self::GovernorateApproved => $to === self::GovernorateDeclined || $to === self::InBatch,
            self::GovernorateDeclined => $to === self::GovernorateApproved,
            self::InBatch => $to === self::Disbursed || $to === self::Rejected,
            self::Disbursed, self::Rejected => $to === self::InBatch,
        };
    }
}

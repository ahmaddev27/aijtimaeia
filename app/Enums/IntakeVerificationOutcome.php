<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the public verification answers; `Failed` is the only answer to every wrong ticket or identity. */
enum IntakeVerificationOutcome: string implements HasArabicLabel
{
    case Verified = 'verified';
    case Failed = 'failed';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Verified => 'تم التحقق',
            self::Failed => __('intake_public.errors.verification_failed'),
            self::Closed => __('intake_public.errors.intake_closed'),
        };
    }
}

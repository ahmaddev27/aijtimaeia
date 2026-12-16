<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/**
 * What the committee did with the amount a governorate proposed for a request (#373). It is worked out from the study
 * every time, never stored, so a revert to «قيد الانتظار» takes the answer back with it.
 */
enum ProposalOutcome: string implements HasArabicLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Changed = 'changed';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'بانتظار اللجنة',
            self::Approved => 'اعتُمد كما هو',
            self::Changed => 'عُدّل',
            self::Rejected => 'لم يُعتمد',
        };
    }

    /** The sentence for the governorate: a changed amount names the amount the committee approved. */
    public function describe(string $approvedAmount): string
    {
        return $this === self::Changed ? $this->label().' إلى '.$approvedAmount : $this->label();
    }
}

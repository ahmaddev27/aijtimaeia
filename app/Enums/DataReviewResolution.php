<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How a reviewer closed a data review item (`data_reviews.resolution`). */
enum DataReviewResolution: string implements HasArabicLabel
{
    case KeepExisting = 'keep_existing';
    case UseIncoming = 'use_incoming';
    case ManualEdit = 'manual_edit';
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::KeepExisting => 'إبقاء الحالي',
            self::UseIncoming => 'استخدام الوارد',
            self::ManualEdit => 'تعديل يدوي',
            self::Dismissed => 'تجاهل',
        };
    }

    public function resultingStatus(): DataReviewStatus
    {
        return $this === self::Dismissed ? DataReviewStatus::Dismissed : DataReviewStatus::Resolved;
    }

    /** Whether the resolution writes a value onto the person. */
    public function appliesValue(): bool
    {
        return $this === self::UseIncoming || $this === self::ManualEdit;
    }
}

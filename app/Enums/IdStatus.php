<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum IdStatus: string implements HasArabicLabel
{
    case Valid = 'valid';
    case InvalidChecksum = 'invalid_checksum';
    case InvalidFormat = 'invalid_format';
    case Missing = 'missing';

    public function label(): string
    {
        return match ($this) {
            self::Valid => 'سليمة',
            self::InvalidChecksum => 'خانة تحقق غلط',
            self::InvalidFormat => 'صيغة غلط',
            self::Missing => 'مفقودة',
        };
    }

    public function needsReview(): bool
    {
        return $this !== self::Valid;
    }
}

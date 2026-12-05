<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The formats of the full data copy. They are audited by value, so the audit screen translates them through label(). */
enum DataCopyFormat: string implements HasArabicLabel
{
    case Xlsx = 'xlsx';
    case Sql = 'sql';

    public function label(): string
    {
        return match ($this) {
            self::Xlsx => 'ملف Excel',
            self::Sql => 'ملف SQL',
        };
    }
}

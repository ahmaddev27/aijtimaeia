<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The answer of one row of a sheet checked against the structure. The values are those of SavedListPlan::status(). */
enum StructureCheckStatus: string implements HasArabicLabel
{
    case Matching = 'ok';
    case Differing = 'differs';
    case NotInStructure = 'missing';
    case NeedsChoice = 'choose';

    public function label(): string
    {
        return match ($this) {
            self::Matching => 'مطابق',
            self::Differing => 'فيه اختلاف',
            self::NotInStructure => 'غير موجود في الهيكل',
            self::NeedsChoice => 'يحتاج اختيار',
        };
    }
}

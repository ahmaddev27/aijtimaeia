<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How one value of a row compares with the value of its person. */
enum StructureCheckFieldState: string implements HasArabicLabel
{
    case Match = 'match';
    case Differs = 'differs';
    case RegistryEmpty = 'registry_empty';
    case NotInSheet = 'not_in_sheet';
    case Unread = 'unread';
    case NotCompared = 'not_compared';

    public function label(): string
    {
        return match ($this) {
            self::Match => 'مطابق',
            self::Differs => 'مختلف',
            self::RegistryEmpty => 'فارغ في الهيكل',
            self::NotInSheet => 'غير مذكور في الملف',
            self::Unread => 'تعذرت قراءته',
            self::NotCompared => 'لم يُقارن',
        };
    }

    public function isDifference(): bool
    {
        return $this === self::Differs || $this === self::RegistryEmpty;
    }
}

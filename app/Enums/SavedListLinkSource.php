<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How a row of a saved list came to be tied to its person. */
enum SavedListLinkSource: string implements HasArabicLabel
{
    case Id = 'id';
    case Name = 'name';
    case Phone = 'phone';
    case Added = 'added';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::Id => 'برقم الهوية',
            self::Name => 'بالاسم',
            self::Phone => 'بالاسم والجوال',
            self::Added => 'أضافه هذا الكشف',
            self::User => 'ربط يدوي',
        };
    }
}

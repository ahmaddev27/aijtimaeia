<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** How the name of a row compares with the name the structure holds. */
enum StructureCheckNameState: string implements HasArabicLabel
{
    case Same = 'same';
    case Spelling = 'spelling';
    case Different = 'different';
    case NotCompared = 'not_compared';

    public function label(): string
    {
        return match ($this) {
            self::Same => 'مطابق',
            self::Spelling => 'اختلاف في الكتابة فقط',
            self::Different => 'مختلف',
            self::NotCompared => 'لم يُقارن',
        };
    }
}

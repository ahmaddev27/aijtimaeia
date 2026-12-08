<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Where a governorate letter stands for the committee; it is computed from the letter and its requests, never stored. */
enum LetterStatus: string implements HasArabicLabel
{
    case New = 'new';
    case Processing = 'processing';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::New => 'جديد',
            self::Processing => 'قيد المعالجة',
            self::Finished => 'منتهي',
        };
    }
}

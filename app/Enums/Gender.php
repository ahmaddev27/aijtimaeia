<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum Gender: string implements HasArabicLabel
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'ذكر',
            self::Female => 'أنثى',
        };
    }
}

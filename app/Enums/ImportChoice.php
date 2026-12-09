<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the user decides for an Excel row whose person differs from the registry (#264). */
enum ImportChoice: string implements HasArabicLabel
{
    case Ours = 'ours';
    case File = 'file';
    case Skip = 'skip';

    public function label(): string
    {
        return match ($this) {
            self::Ours => 'بياناتنا',
            self::File => 'بيانات الملف',
            self::Skip => 'تخطي الصف',
        };
    }
}

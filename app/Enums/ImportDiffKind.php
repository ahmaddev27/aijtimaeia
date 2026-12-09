<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** Why an Excel row differs from the registry (#264): the id is unknown, the name differs, or other fields differ. */
enum ImportDiffKind: string implements HasArabicLabel
{
    case Missing = 'missing';
    case Name = 'name';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Missing => 'هوية غير موجودة في الهيكل',
            self::Name => 'اسم مختلف',
            self::Other => 'حقول أخرى مختلفة',
        };
    }
}

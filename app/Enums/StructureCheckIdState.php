<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** What the ID check of a row found. */
enum StructureCheckIdState: string implements HasArabicLabel
{
    case Found = 'found';
    case NotFound = 'not_found';
    case Invalid = 'invalid';
    case Missing = 'missing';
    case OtherName = 'other_name';

    public function label(): string
    {
        return match ($this) {
            self::Found => 'موجودة في الهيكل',
            self::NotFound => 'غير موجودة في الهيكل',
            self::Invalid => 'رقم الهوية غير صحيح',
            self::Missing => 'غير مذكورة في الملف',
            self::OtherName => 'مسجلة باسم آخر',
        };
    }
}

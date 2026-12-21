<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum RoleSource: string implements HasArabicLabel
{
    case Main = 'main';
    case Allowance = 'allowance';
    case Leadership = 'leadership';
    case Councils = 'councils';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Main => 'الملف الأساسي',
            self::Allowance => 'كشف النثرية وأمناء السر',
            self::Leadership => 'هيئة قيادة الساحة',
            self::Councils => 'المجالس التنظيمية',
            self::Manual => 'يدوي',
        };
    }
}

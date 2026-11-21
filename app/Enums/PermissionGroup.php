<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum PermissionGroup: string implements HasArabicLabel
{
    case Persons = 'persons';
    case CaseStudies = 'case_studies';
    case Disbursements = 'disbursements';
    case Reports = 'reports';
    case Administration = 'administration';

    public function label(): string
    {
        return match ($this) {
            self::Persons => 'الأشخاص',
            self::CaseStudies => 'دراسات الحالة',
            self::Disbursements => 'الصرف',
            self::Reports => 'التقارير',
            self::Administration => 'الإدارة',
        };
    }
}

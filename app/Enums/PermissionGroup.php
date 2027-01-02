<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

enum PermissionGroup: string implements HasArabicLabel
{
    case Persons = 'persons';
    case CaseStudies = 'case_studies';
    case Disbursements = 'disbursements';
    case ExternalCases = 'external_cases';
    case MemberRequests = 'member_requests';
    case Martyrs = 'martyrs';
    case Reports = 'reports';
    case Administration = 'administration';

    public function label(): string
    {
        return match ($this) {
            self::Persons => 'الهيكل',
            self::CaseStudies => 'دراسات الحالة',
            self::Disbursements => 'الصرف',
            self::ExternalCases => 'حالات إنسانية',
            self::MemberRequests => 'طلبات الأعضاء',
            self::Martyrs => 'بيانات الشهداء',
            self::Reports => 'التقارير',
            self::Administration => 'الإدارة',
        };
    }
}

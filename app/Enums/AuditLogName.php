<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/** The `log_name` values of the audit trail (DATA_MODEL §9.2). */
enum AuditLogName: string implements HasArabicLabel
{
    case Person = 'person';
    case PersonView = 'person_view';
    case CaseStudy = 'case_study';
    case ExternalCase = 'external_case';
    case Correspondence = 'correspondence';
    case Export = 'export';
    case Auth = 'auth';
    case User = 'user';
    case Settings = 'settings';
    case Lookup = 'lookup';
    case DataReview = 'data_review';
    case Import = 'import';
    case Intake = 'intake';
    case Budget = 'budget';
    case Martyr = 'martyr';
    case AuditLog = 'audit_log';

    public function label(): string
    {
        return match ($this) {
            self::Person => 'الهيكل',
            self::PersonView => 'عرض تفاصيل شخص',
            self::CaseStudy => 'دراسات الحالة',
            self::ExternalCase => 'حالات إنسانية',
            self::Correspondence => 'المراسلات',
            self::Export => 'التصدير',
            self::Auth => 'الدخول والخروج',
            self::User => 'المستخدمون',
            self::Settings => 'الإعدادات',
            self::Lookup => 'الجداول المرجعية',
            self::DataReview => 'مراجعة البيانات',
            self::Import => 'الاستيراد',
            self::Intake => 'استقبال الطلبات',
            self::Budget => 'موازنات المحافظات',
            self::Martyr => 'بيانات الشهداء',
            self::AuditLog => 'سجل التدقيق',
        };
    }
}

<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/**
 * The permission catalog (SRS §4.2). The backed value is the key stored in the
 * `permissions` table and checked on the server; label() is the only text the UI shows.
 */
enum Permission: string implements HasArabicLabel
{
    case PersonsView = 'persons.view';
    case PersonsCreate = 'persons.create';
    case PersonsUpdate = 'persons.update';
    case PersonsDelete = 'persons.delete';
    case PersonsExport = 'persons.export';
    case PersonsViewSources = 'persons.view_sources';
    case SavedListsView = 'saved_lists.view';
    case SavedListsManage = 'saved_lists.manage';

    case CaseStudiesView = 'case_studies.view';
    case CaseStudiesCreate = 'case_studies.create';
    case CaseStudiesUpdate = 'case_studies.update';
    case CaseStudiesDelete = 'case_studies.delete';
    case CaseStudiesExport = 'case_studies.export';
    case CaseStudiesPrint = 'case_studies.print';
    case CaseStudiesImport = 'case_studies.import';

    case CorrespondencesView = 'correspondences.view';
    case CorrespondencesCreate = 'correspondences.create';

    case DisbursementsView = 'disbursements.view';
    case DisbursementsApprove = 'disbursements.approve';
    case DisbursementsReject = 'disbursements.reject';
    case DisbursementsRevert = 'disbursements.revert';

    case ExternalCasesView = 'external_cases.view';
    case ExternalCasesAllGovernorates = 'external_cases.all_governorates';
    case ExternalCasesCreate = 'external_cases.create';
    case ExternalCasesUpdate = 'external_cases.update';
    case ExternalCasesDelete = 'external_cases.delete';
    case ExternalCasesBatch = 'external_cases.batch';
    case ExternalCasesPrint = 'external_cases.print';
    case ExternalCasesExport = 'external_cases.export';

    case MemberRequestsView = 'member_requests.view';
    case MemberRequestsAllGovernorates = 'member_requests.all_governorates';
    case MemberRequestsReview = 'member_requests.review';
    case MemberRequestsToggleIntake = 'member_requests.toggle_intake';
    case MemberRequestsSendLetter = 'member_requests.send_letter';
    case MemberRequestsAdd = 'member_requests.add';
    case GovernorateLettersView = 'governorate_letters.view';
    case GovernorateLettersPrint = 'governorate_letters.print';
    case IntakeTicketsManage = 'intake_tickets.manage';
    case IntakeTicketsSetQuota = 'intake_tickets.set_quota';

    case MartyrsView = 'martyrs.view';
    case MartyrsManage = 'martyrs.manage';
    case MartyrsExport = 'martyrs.export';

    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';

    case DataReviewManage = 'data_review.manage';
    case LookupsManage = 'lookups.manage';
    case UsersManage = 'users.manage';
    case RolesManage = 'roles.manage';
    case SettingsManage = 'settings.manage';
    case AuditView = 'audit.view';
    case DataExportFull = 'data.export_full';

    case BudgetsView = 'budgets.view';
    case BudgetsManage = 'budgets.manage';

    public function label(): string
    {
        return match ($this) {
            self::PersonsView => 'عرض الهيكل',
            self::PersonsCreate => 'إضافة شخص',
            self::PersonsUpdate => 'تعديل بيانات شخص',
            self::PersonsDelete => 'حذف شخص',
            self::PersonsExport => 'تصدير الهيكل',
            self::PersonsViewSources => 'عرض مصادر البيانات',
            self::SavedListsView => 'عرض الكشوفات المحفوظة',
            self::SavedListsManage => 'إدارة الكشوفات المحفوظة',
            self::CaseStudiesView => 'عرض الدراسات',
            self::CaseStudiesCreate => 'إنشاء دراسة',
            self::CaseStudiesUpdate => 'تعديل دراسة',
            self::CaseStudiesDelete => 'حذف دراسة',
            self::CaseStudiesExport => 'تصدير الدراسات',
            self::CaseStudiesPrint => 'طباعة الكتاب',
            self::CorrespondencesView => 'عرض المراسلات وإعادة طباعتها',
            self::CorrespondencesCreate => 'إنشاء مراسلة فردية أو جماعية',
            self::CaseStudiesImport => 'استيراد دراسات الحالة',
            self::DisbursementsView => 'عرض الاعتماد والصرف',
            self::DisbursementsApprove => 'تأكيد الصرف',
            self::DisbursementsReject => 'رفض الدراسة',
            self::DisbursementsRevert => 'التراجع عن الصرف أو الرفض',
            self::ExternalCasesView => 'عرض الحالات الإنسانية',
            self::ExternalCasesAllGovernorates => 'كل المحافظات في الحالات الإنسانية',
            self::ExternalCasesCreate => 'إضافة حالة إنسانية',
            self::ExternalCasesUpdate => 'تعديل حالة إنسانية',
            self::ExternalCasesDelete => 'حذف حالة إنسانية',
            self::ExternalCasesBatch => 'إنشاء كشف الحالات الإنسانية',
            self::ExternalCasesPrint => 'طباعة كتاب حالة إنسانية',
            self::ExternalCasesExport => 'تصدير الحالات الإنسانية',
            self::MemberRequestsView => 'عرض طلبات الأعضاء',
            self::MemberRequestsAllGovernorates => 'كل المحافظات في طلبات الأعضاء',
            self::MemberRequestsReview => 'مراجعة طلبات الأعضاء واعتمادها',
            self::MemberRequestsToggleIntake => 'إيقاف استقبال الطلبات وتشغيله',
            self::MemberRequestsSendLetter => 'إرسال كتاب للجنة بالطلبات المقبولة',
            self::MemberRequestsAdd => 'إضافة حالات للمحافظة بالهوية أو بملف إكسل',
            self::GovernorateLettersView => 'عرض الكتب الواردة من المحافظات',
            self::GovernorateLettersPrint => 'طباعة الكتب الواردة من المحافظات',
            self::IntakeTicketsManage => 'إدارة تذاكر الطلبات',
            self::IntakeTicketsSetQuota => 'توليد التذاكر دون سقف',
            self::MartyrsView => 'عرض بيانات الشهداء',
            self::MartyrsManage => 'إدارة بيانات الشهداء ومراجعة تحديثاتها',
            self::MartyrsExport => 'تصدير بيانات الشهداء',
            self::ReportsView => 'عرض التقارير',
            self::ReportsExport => 'تصدير التقارير',
            self::DataReviewManage => 'إدارة مراجعة البيانات',
            self::LookupsManage => 'إدارة الجداول المرجعية',
            self::UsersManage => 'إدارة المستخدمين',
            self::RolesManage => 'إدارة الأدوار',
            self::SettingsManage => 'إدارة الإعدادات',
            self::AuditView => 'عرض سجل التدقيق',
            self::DataExportFull => 'تنزيل نسخة كاملة من البيانات',
            self::BudgetsView => 'عرض موازنات المحافظات',
            self::BudgetsManage => 'إدارة موازنات المحافظات',
        };
    }

    public function group(): PermissionGroup
    {
        return match (true) {
            str_starts_with($this->value, 'persons.'), str_starts_with($this->value, 'saved_lists.') => PermissionGroup::Persons,
            str_starts_with($this->value, 'case_studies.'), str_starts_with($this->value, 'correspondences.') => PermissionGroup::CaseStudies,
            str_starts_with($this->value, 'disbursements.') => PermissionGroup::Disbursements,
            str_starts_with($this->value, 'external_cases.') => PermissionGroup::ExternalCases,
            str_starts_with($this->value, 'member_requests.'), str_starts_with($this->value, 'intake_tickets.'), str_starts_with($this->value, 'governorate_letters.') => PermissionGroup::MemberRequests,
            str_starts_with($this->value, 'martyrs.') => PermissionGroup::Martyrs,
            str_starts_with($this->value, 'reports.') => PermissionGroup::Reports,
            default => PermissionGroup::Administration,
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $permission): string => $permission->value, self::cases());
    }

    /**
     * Permissions of one group, in catalog order.
     *
     * @return list<self>
     */
    public static function inGroup(PermissionGroup $group): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $permission): bool => $permission->group() === $group,
        ));
    }
}

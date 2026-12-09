<?php

namespace App\Enums;

use App\Enums\Contracts\HasArabicLabel;

/**
 * The built-in roles (SRS §2.3). The value is the key stored in the `roles` table.
 * The super admin holds no permissions: `Gate::before` grants it everything.
 */
enum RoleName: string implements HasArabicLabel
{
    case SuperAdmin = 'super_admin';
    case SystemManager = 'system_manager';
    case DataEntry = 'data_entry';
    case SocialResearcher = 'social_researcher';
    case DisbursementApprover = 'disbursement_approver';
    case ReportsViewer = 'reports_viewer';
    case GovernorateStaff = 'governorate_staff';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'السوبر أدمن',
            self::SystemManager => 'مدير النظام',
            self::DataEntry => 'مستعلم/مدخل بيانات',
            self::SocialResearcher => 'باحث اجتماعي',
            self::DisbursementApprover => 'معتمد صرف',
            self::ReportsViewer => 'مشاهد تقارير',
            self::GovernorateStaff => 'موظف محافظة',
        };
    }

    /**
     * The templates the seeder creates; the super admin is created by the command.
     *
     * @return list<self>
     */
    public static function templates(): array
    {
        return array_values(array_filter(self::cases(), fn (self $role): bool => $role !== self::SuperAdmin));
    }

    /**
     * Default permission keys of a template role (SRS §2.3).
     *
     * @return list<string>
     */
    public function defaultPermissions(): array
    {
        $permissions = match ($this) {
            self::SuperAdmin => [],
            // Importing case studies is the super admin's alone until an administrator grants it to a role by hand.
            self::SystemManager => array_values(array_filter(Permission::cases(), fn (Permission $permission): bool => $permission !== Permission::CaseStudiesImport)),
            self::DataEntry => [
                Permission::PersonsView, Permission::PersonsCreate, Permission::PersonsUpdate, Permission::PersonsExport,
            ],
            self::SocialResearcher => [
                Permission::PersonsView, Permission::PersonsCreate, Permission::PersonsUpdate,
                Permission::CaseStudiesView, Permission::CaseStudiesCreate, Permission::CaseStudiesUpdate,
                Permission::CaseStudiesPrint, Permission::CaseStudiesExport,
                Permission::CorrespondencesView, Permission::CorrespondencesCreate,
            ],
            self::DisbursementApprover => [
                Permission::PersonsView,
                Permission::CaseStudiesView, Permission::CaseStudiesPrint, Permission::CaseStudiesExport,
                Permission::CorrespondencesView, Permission::CorrespondencesCreate,
                Permission::DisbursementsView, Permission::DisbursementsApprove, Permission::DisbursementsReject,
            ],
            self::ReportsViewer => [Permission::ReportsView, Permission::ReportsExport],
            // The portal account of a governorate: it follows the member requests of its governorate, decides them, adds cases itself (#263) and sends the letter, and nothing else.
            self::GovernorateStaff => [Permission::MemberRequestsView, Permission::MemberRequestsReview, Permission::MemberRequestsSendLetter, Permission::MemberRequestsAdd],
        };

        return array_map(fn (Permission $permission): string => $permission->value, $permissions);
    }

    /** A role of the governorate portal: its accounts are managed on their own screen, never on the users or roles screens. */
    public function isPortalRole(): bool
    {
        return $this === self::GovernorateStaff;
    }

    /** @return list<string> */
    public static function portalRoleNames(): array
    {
        return array_values(array_map(
            fn (self $role): string => $role->value,
            array_filter(self::cases(), fn (self $role): bool => $role->isPortalRole()),
        ));
    }
}

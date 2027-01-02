import type { LucideIcon } from 'lucide-react';
import {
    BarChart3,
    BookUser,
    ClipboardCheck,
    ClipboardList,
    Database,
    DatabaseBackup,
    FileCheck,
    FileSearch,
    FileText,
    Flower2,
    HandCoins,
    Hourglass,
    Mailbox,
    Landmark,
    LayoutGrid,
    ListChecks,
    Mail,
    Search,
    ScrollText,
    Settings,
    ShieldCheck,
    Ticket,
    ToggleRight,
    UserRoundSearch,
    Users,
} from 'lucide-react';
import { dashboard } from '@/routes';
import { index as dataCopyIndex } from '@/routes/admin/data-copy';
import { index as dataReviewsIndex } from '@/routes/admin/data-reviews';
import { index as governorateAccountsIndex } from '@/routes/admin/governorate-accounts';
import { index as intakeTicketsIndex } from '@/routes/admin/intake-tickets';
import { edit as letterSettingsEdit } from '@/routes/admin/letter-settings';
import { index as lookupsIndex } from '@/routes/admin/lookups';
import { index as memberIntakeIndex } from '@/routes/admin/member-intake';
import { index as usersIndex } from '@/routes/admin/users';
import { index as auditIndex } from '@/routes/audit';
import { index as budgetsIndex } from '@/routes/budgets';
import { index as caseStudiesIndex } from '@/routes/case-studies';
import { index as correspondencesIndex } from '@/routes/correspondences';
import {
    index as disbursementsIndex,
    pending as pendingList,
} from '@/routes/disbursements';
import { index as externalCaseBatchesIndex } from '@/routes/external-case-batches';
import { index as externalCasesIndex } from '@/routes/external-cases';
import { index as incomingLettersIndex } from '@/routes/incoming-letters';
import { index as martyrsIndex } from '@/routes/martyrs';
import { index as personsIndex } from '@/routes/persons';
import {
    lists as reportsLists,
    quality as reportsQuality,
    structure as reportsStructure,
    tasks as reportsTasks,
    caseStudies as reportsCaseStudies,
    disbursements as reportsDisbursements,
} from '@/routes/reports';
import { index as rolesIndex } from '@/routes/roles';
import { index as savedListsIndex } from '@/routes/saved-lists';
import { index as sheetCheckIndex } from '@/routes/sheet-check';
import { index as structureCheckIndex } from '@/routes/structure-check';
import type { NavItem } from '@/types';

export type PermissionNavItem = Omit<NavItem, 'href' | 'icon'> & {
    /** Permission(s) required to see the item, all of them; null means any signed-in user. */
    permission: string | string[] | null;
    /** Null until the section's route exists: such items are never rendered. */
    href: NavItem['href'] | null;
    icon: LucideIcon;
    /** A one-word label for the bottom tab bar, where the full title is cut off. */
    shortTitle?: string;
    /** The label inside its own sidebar group, where the group name already says the rest. */
    groupTitle?: string;
    /** The shared prop that holds a counter shown next to the title while it is above zero. */
    badge?: 'incomingLetters';
};

/**
 * The planned sections. A section gets its `href` in the issue that adds its
 * route; until then it stays hidden for everyone.
 */
export const navigationItems: PermissionNavItem[] = [
    {
        title: 'الرئيسية',
        href: dashboard(),
        icon: LayoutGrid,
        permission: null,
    },
    {
        title: 'الاستعلام',
        href: personsIndex(),
        icon: Search,
        permission: 'persons.view',
    },
    {
        title: 'دراسات الحالة',
        shortTitle: 'الدراسات',
        href: caseStudiesIndex(),
        icon: ClipboardList,
        permission: 'case_studies.view',
    },
    {
        title: 'مراسلات الساحة',
        href: correspondencesIndex(),
        icon: Mail,
        permission: 'correspondences.view',
    },
    {
        title: 'حالات إنسانية',
        shortTitle: 'حالات إنسانية',
        groupTitle: 'الحالات',
        href: externalCasesIndex(),
        icon: UserRoundSearch,
        permission: 'external_cases.view',
    },
    {
        title: 'كشوف الحالات الإنسانية',
        shortTitle: 'الكشوف',
        groupTitle: 'الكشوف',
        href: externalCaseBatchesIndex(),
        icon: ListChecks,
        permission: 'external_cases.view',
    },
    {
        title: 'الاعتماد والصرف',
        shortTitle: 'الصرف',
        href: disbursementsIndex(),
        icon: HandCoins,
        permission: 'disbursements.view',
    },
    // Placed after the sections of every role's first four, so the phone tabs do not move.
    {
        title: 'فحص الكشوفات',
        shortTitle: 'الفحص',
        href: sheetCheckIndex(),
        icon: FileSearch,
        permission: ['case_studies.view', 'persons.view'],
    },
    {
        title: 'فحص الكشوفات على الهيكل',
        shortTitle: 'فحص الهيكل',
        href: structureCheckIndex(),
        icon: FileCheck,
        permission: 'persons.view',
    },
    {
        title: 'الكشوفات المحفوظة',
        shortTitle: 'المحفوظة',
        href: savedListsIndex(),
        icon: BookUser,
        permission: ['persons.view', 'saved_lists.view'],
    },
    {
        title: 'بيانات الشهداء',
        shortTitle: 'الشهداء',
        href: martyrsIndex(),
        icon: Flower2,
        permission: 'martyrs.view',
    },
    {
        title: 'التقارير',
        href: reportsStructure(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'تذاكر الطلبات',
        href: intakeTicketsIndex(),
        icon: Ticket,
        permission: 'intake_tickets.manage',
    },
    {
        title: 'استقبال الطلبات',
        href: memberIntakeIndex(),
        icon: ToggleRight,
        permission: 'member_requests.toggle_intake',
    },
    {
        title: 'الكتب الواردة من المحافظات',
        shortTitle: 'الكتب',
        href: incomingLettersIndex(),
        icon: Mailbox,
        permission: 'governorate_letters.view',
        badge: 'incomingLetters',
    },
    { title: 'الإدارة', href: null, icon: Settings, permission: 'admin.view' },
    {
        title: 'الأدوار والصلاحيات',
        href: rolesIndex(),
        icon: ShieldCheck,
        permission: 'roles.manage',
    },
    {
        title: 'المستخدمون',
        href: usersIndex(),
        icon: Users,
        permission: 'users.manage',
    },
    {
        title: 'حسابات المحافظات',
        href: governorateAccountsIndex(),
        icon: Landmark,
        permission: 'users.manage',
    },
    {
        title: 'سجل التدقيق',
        href: auditIndex(),
        icon: ScrollText,
        permission: 'audit.view',
    },
    {
        title: 'مراجعة البيانات',
        href: dataReviewsIndex(),
        icon: ClipboardCheck,
        permission: 'data_review.manage',
    },
    {
        title: 'الجداول المرجعية',
        href: lookupsIndex(),
        icon: Database,
        permission: 'lookups.manage',
    },
    {
        title: 'إعدادات الكتاب',
        href: letterSettingsEdit(),
        icon: FileText,
        permission: 'settings.manage',
    },
    {
        title: 'نسخة من البيانات',
        href: dataCopyIndex(),
        icon: DatabaseBackup,
        permission: 'data.export_full',
    },
    {
        title: 'تقرير الهيكل',
        href: reportsStructure(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'تقرير الدراسات',
        href: reportsCaseStudies(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'تقرير المهام',
        href: reportsTasks(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'تقرير القوائم',
        href: reportsLists(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'تقرير جودة البيانات',
        href: reportsQuality(),
        icon: BarChart3,
        permission: ['reports.view', 'data_review.manage'],
    },
    {
        title: 'تقرير الصرف',
        href: reportsDisbursements(),
        icon: BarChart3,
        permission: 'reports.view',
    },
    {
        title: 'موازنات المحافظات',
        href: budgetsIndex(),
        icon: Landmark,
        permission: 'budgets.view',
    },
    {
        title: 'قيد الانتظار',
        href: pendingList(),
        icon: Hourglass,
        permission: 'disbursements.view',
    },
];

export type VisibleNavItem = NavItem & {
    icon: LucideIcon;
    shortTitle?: string;
    groupTitle?: string;
    badge?: 'incomingLetters';
};

/** Keeps the items the user may see and whose route exists. */
export function visibleNavItems(
    items: PermissionNavItem[],
    permissions: string[],
): VisibleNavItem[] {
    return items.flatMap(({ permission, href, ...item }) => {
        const allowed =
            permission === null ||
            [permission].flat().every((name) => permissions.includes(name));

        return allowed && href !== null ? [{ ...item, href }] : [];
    });
}

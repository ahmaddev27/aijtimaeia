import {
    FileSpreadsheet,
    Inbox,
    LayoutGrid,
    Send,
    UserCog,
    UserPlus,
} from 'lucide-react';
import type { PermissionNavItem } from '@/lib/navigation';
import { home } from '@/routes/governorate';
import { create as casesCreate } from '@/routes/governorate/cases';
import { create as casesImport } from '@/routes/governorate/cases/import';
import { index as lettersIndex } from '@/routes/governorate/letters';
import { index as memberRequestsIndex } from '@/routes/governorate/member-requests';
import { edit as profileEdit } from '@/routes/profile';
import type { AccountType } from '@/types';

/** A governorate account lives in its own portal, so its menu is this short list and never the main one. */
export const portalNavigationItems: PermissionNavItem[] = [
    {
        title: 'الرئيسية',
        href: home(),
        icon: LayoutGrid,
        permission: null,
    },
    {
        title: 'طلبات المساعدة',
        shortTitle: 'الطلبات',
        href: memberRequestsIndex(),
        icon: Inbox,
        permission: null,
    },
    {
        title: 'إضافة حالة',
        shortTitle: 'إضافة',
        href: casesCreate(),
        icon: UserPlus,
        permission: 'member_requests.add',
    },
    {
        title: 'استيراد حالات',
        shortTitle: 'استيراد',
        href: casesImport(),
        icon: FileSpreadsheet,
        permission: 'member_requests.add',
    },
    {
        title: 'الكتب المرسلة',
        href: lettersIndex(),
        icon: Send,
        permission: 'member_requests.send_letter',
    },
    {
        title: 'إعدادات الحساب',
        href: profileEdit(),
        icon: UserCog,
        permission: null,
    },
];

export const isGovernorateAccount = (
    accountType: AccountType | undefined,
): boolean => accountType === 'governorate';

/** Where the logo leads: the portal's home page for a governorate account, the dashboard for everyone else. */
export const portalHome = () => home();

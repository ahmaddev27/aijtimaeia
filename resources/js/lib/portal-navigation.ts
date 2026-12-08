import { Inbox, Send, UserCog } from 'lucide-react';
import type { PermissionNavItem } from '@/lib/navigation';
import { index as lettersIndex } from '@/routes/governorate/letters';
import { index as memberRequestsIndex } from '@/routes/governorate/member-requests';
import { edit as profileEdit } from '@/routes/profile';
import type { AccountType } from '@/types';

/** A governorate account lives in its own portal, so its menu is this short list and never the main one. */
export const portalNavigationItems: PermissionNavItem[] = [
    {
        title: 'طلبات المساعدة',
        href: memberRequestsIndex(),
        icon: Inbox,
        permission: null,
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

/** Where the logo leads: the portal list for a governorate account, the dashboard for everyone else. */
export const portalHome = () => memberRequestsIndex();

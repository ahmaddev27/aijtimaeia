import { usePage } from '@inertiajs/react';
import type { VisibleNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import { groupVisibleNav } from '@/lib/navigation-groups';
import {
    isGovernorateAccount,
    portalNavigationItems,
} from '@/lib/portal-navigation';

/** Whether the signed-in user is a governorate account, which has the portal menu only. */
export function useIsGovernorateAccount(): boolean {
    const { auth } = usePage().props;

    return isGovernorateAccount(auth.user?.account_type);
}

/** The menu items the signed-in user may see (permissions come from shared props). */
export function useVisibleNav(): VisibleNavItem[] {
    const { auth } = usePage().props;
    const portal = useIsGovernorateAccount();

    return visibleNavItems(
        portal ? portalNavigationItems : navigationItems,
        auth.permissions,
    );
}

/** The same items split into the labelled sidebar groups; the portal menu is one group without a heading. */
export function useVisibleNavGroups(): VisibleNavGroup[] {
    const items = useVisibleNav();
    const portal = useIsGovernorateAccount();

    if (portal) {
        return groupVisibleNav(items, [
            {
                id: 'portal',
                label: 'البوابة',
                titles: portalNavigationItems.map((item) => item.title),
                hideLabel: true,
            },
        ]);
    }

    return groupVisibleNav(items);
}

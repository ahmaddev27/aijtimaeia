import { usePage } from '@inertiajs/react';
import type { VisibleNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';
import type { VisibleNavGroup } from '@/lib/navigation-groups';
import { groupVisibleNav } from '@/lib/navigation-groups';

/** The menu items the signed-in user may see (permissions come from shared props). */
export function useVisibleNav(): VisibleNavItem[] {
    const { auth } = usePage().props;

    return visibleNavItems(navigationItems, auth.permissions);
}

/** The same items split into the labelled sidebar groups. */
export function useVisibleNavGroups(): VisibleNavGroup[] {
    return groupVisibleNav(useVisibleNav());
}

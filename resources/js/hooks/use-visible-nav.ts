import { usePage } from '@inertiajs/react';
import type { VisibleNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';

/** The menu items the signed-in user may see (permissions come from shared props). */
export function useVisibleNav(): VisibleNavItem[] {
    const { auth } = usePage().props;

    return visibleNavItems(navigationItems, auth.permissions);
}

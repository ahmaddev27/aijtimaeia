import type { VisibleNavItem } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';

export type NavigationGroup = {
    id: string;
    label: string;
    /** Item titles in display order; a title not listed anywhere lands in the fallback group. */
    titles: string[];
    /** The first group (home) is rendered without a heading. */
    hideLabel?: boolean;
};

export type VisibleNavGroup = {
    id: string;
    /** Null when the group is rendered without a heading. */
    label: string | null;
    items: VisibleNavItem[];
};

export const FALLBACK_GROUP: NavigationGroup = {
    id: 'other',
    label: 'أخرى',
    titles: [],
};

/** Kept apart from navigation.ts so parallel features can add items without touching the grouping. */
export const navigationGroups: NavigationGroup[] = [
    { id: 'home', label: 'الرئيسية', titles: ['الرئيسية'], hideLabel: true },
    { id: 'persons', label: 'الأشخاص', titles: ['الاستعلام'] },
    {
        id: 'case-studies',
        label: 'دراسات الحالة',
        titles: ['دراسات الحالة'],
    },
    {
        id: 'disbursements',
        label: 'الاعتماد والصرف',
        titles: ['الاعتماد والصرف', 'قيد الانتظار'],
    },
    {
        id: 'reports',
        label: 'التقارير',
        titles: [
            'التقارير',
            'تقرير الهيكل',
            'تقرير المهام',
            'تقرير القوائم',
            'تقرير جودة البيانات',
            'تقرير الدراسات',
            'تقرير الصرف',
        ],
    },
    {
        id: 'admin',
        label: 'الإدارة',
        titles: [
            'المستخدمون',
            'الأدوار والصلاحيات',
            'الجداول المرجعية',
            'مراجعة البيانات',
            'إعدادات الكتاب',
            'سجل التدقيق',
        ],
    },
];

const toGroup = (group: NavigationGroup, items: VisibleNavItem[]) => ({
    id: group.id,
    label: group.hideLabel ? null : group.label,
    items,
});

/** Groups the visible items in order; groups without a visible item are dropped. */
export function groupVisibleNav(
    items: VisibleNavItem[],
    groups: NavigationGroup[] = navigationGroups,
): VisibleNavGroup[] {
    const mapped = new Set(groups.flatMap((group) => group.titles));
    const unmapped = items.filter((item) => !mapped.has(item.title));

    return [...groups, { ...FALLBACK_GROUP, titles: [] }]
        .map((group, index) => {
            const isFallback = index === groups.length;
            const found = isFallback
                ? unmapped
                : group.titles.flatMap((title) =>
                      items.filter((item) => item.title === title),
                  );

            return toGroup(group, found);
        })
        .filter((group) => group.items.length > 0);
}

const pathOf = (href: VisibleNavItem['href']): string =>
    new URL(toUrl(href), 'http://localhost').pathname;

/** The item's page or any page nested under it (a detail page keeps its list active). */
export function isActiveNavItem(
    currentPath: string,
    href: VisibleNavItem['href'],
): boolean {
    const base = pathOf(href).replace(/\/$/, '');

    return currentPath === base || currentPath.startsWith(`${base}/`);
}

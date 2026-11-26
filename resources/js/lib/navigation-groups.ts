import type { VisibleNavItem } from '@/lib/navigation';
import { toUrl } from '@/lib/utils';

export type NavigationGroup = {
    id: string;
    label: string;
    /** Item titles in display order; a title not listed anywhere lands in the fallback group. */
    titles: string[];
    /** The first group (home) is rendered without a heading. */
    hideLabel?: boolean;
    /** Long groups fold into one heading row that opens and closes the items. */
    collapsible?: boolean;
};

export type VisibleNavGroup = {
    id: string;
    /** Null when the group is rendered without a heading. */
    label: string | null;
    items: VisibleNavItem[];
    collapsible: boolean;
};

export const FALLBACK_GROUP: NavigationGroup = {
    id: 'other',
    label: 'أخرى',
    titles: [],
};

/** Kept apart from navigation.ts so parallel features can add items without touching the grouping. */
export const navigationGroups: NavigationGroup[] = [
    { id: 'home', label: 'الرئيسية', titles: ['الرئيسية'], hideLabel: true },
    {
        id: 'persons',
        label: 'الهيكل',
        titles: ['الاستعلام', 'مراجعة البيانات'],
    },
    {
        id: 'case-studies',
        label: 'دراسات الحالة والصرف',
        titles: ['دراسات الحالة', 'الاعتماد والصرف', 'قيد الانتظار'],
    },
    {
        id: 'reports',
        label: 'التقارير',
        collapsible: true,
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
        collapsible: true,
        titles: [
            'المستخدمون',
            'الأدوار والصلاحيات',
            'الجداول المرجعية',
            'إعدادات الكتاب',
            'سجل التدقيق',
        ],
    },
];

const toGroup = (group: NavigationGroup, items: VisibleNavItem[]) => ({
    id: group.id,
    label: group.hideLabel ? null : group.label,
    items,
    collapsible: group.collapsible === true,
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

const baseOf = (href: VisibleNavItem['href']): string =>
    pathOf(href).replace(/\/$/, '');

const matches = (currentPath: string, base: string): boolean =>
    currentPath === base || currentPath.startsWith(`${base}/`);

/** The item's page or any page nested under it (a detail page keeps its list active). */
export function isActiveNavItem(
    currentPath: string,
    href: VisibleNavItem['href'],
): boolean {
    return matches(currentPath, baseOf(href));
}

/**
 * The one item that owns the current page: the longest matching path wins, so
 * `/disbursements/pending` lights «قيد الانتظار» and not «الاعتماد والصرف».
 * Items that share a path resolve to the later one (the more specific entry).
 */
export function activeNavItem<T extends { href: VisibleNavItem['href'] }>(
    currentPath: string,
    items: T[],
): T | null {
    let best: T | null = null;
    let bestLength = -1;

    for (const item of items) {
        const base = baseOf(item.href);

        if (matches(currentPath, base) && base.length >= bestLength) {
            best = item;
            bestLength = base.length;
        }
    }

    return best;
}

/** The id of the group that holds the current page, if any. */
export function activeGroupId(
    currentPath: string,
    groups: VisibleNavGroup[],
): string | null {
    const active = activeNavItem(
        currentPath,
        groups.flatMap((group) => group.items),
    );

    return (
        groups.find((group) => active && group.items.includes(active))?.id ??
        null
    );
}

export type OpenGroups = Record<string, boolean>;

/** Reads the saved open/closed state of the collapsible groups; anything unreadable counts as empty. */
export function parseOpenGroups(raw: string | null | undefined): OpenGroups {
    try {
        const parsed: unknown = JSON.parse(raw ?? '');

        if (typeof parsed !== 'object' || parsed === null) {
            return {};
        }

        return Object.fromEntries(
            Object.entries(parsed).filter(
                (entry): entry is [string, boolean] =>
                    typeof entry[1] === 'boolean',
            ),
        );
    } catch {
        return {};
    }
}

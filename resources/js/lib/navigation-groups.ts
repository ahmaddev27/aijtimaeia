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
        titles: [
            'دراسات الحالة',
            'مراسلات الساحة',
            'الاعتماد والصرف',
            'فحص الكشوفات',
            'فحص الكشوفات على الهيكل',
            'الكشوفات المحفوظة',
            'قيد الانتظار',
        ],
    },
    {
        id: 'humanitarian-cases',
        label: 'الحالات الإنسانية',
        titles: ['حالات إنسانية', 'كشوف الحالات الإنسانية'],
    },
    { id: 'martyrs', label: 'الشهداء', titles: ['بيانات الشهداء'] },
    {
        id: 'member-requests',
        label: 'طلبات الأعضاء',
        titles: [
            'تذاكر الطلبات',
            'استقبال الطلبات',
            'الكتب الواردة من المحافظات',
        ],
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
            'موازنات المحافظات',
        ],
    },
    {
        id: 'admin',
        label: 'الإدارة',
        collapsible: true,
        titles: [
            'المستخدمون',
            'حسابات المحافظات',
            'الأدوار والصلاحيات',
            'الجداول المرجعية',
            'إعدادات الكتاب',
            'نسخة من البيانات',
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

/** Menu rows are h-8 with gap-1; only the content of a closed group is missing from the DOM. */
const ITEM_HEIGHT = 32;
const ITEM_GAP = 4;

/** Height the items of a group take once it is open. */
export function groupContentHeight(group: VisibleNavGroup): number {
    const count = group.items.length;

    return count === 0 ? 0 : count * ITEM_HEIGHT + (count - 1) * ITEM_GAP;
}

/** Content height the DOM does not hold yet: the items of every collapsible group that is closed. */
export function closedContentHeight(
    groups: VisibleNavGroup[],
    isOpen: (id: string) => boolean,
): number {
    return groups
        .filter((group) => group.collapsible && !isOpen(group.id))
        .reduce((sum, group) => sum + groupContentHeight(group), 0);
}

export type NavMeasure = {
    /** clientHeight of the sidebar's scroll area (header and footer are outside it). */
    available: number;
    /** offsetHeight of the nav as rendered right now. */
    current: number;
    /** closedContentHeight() for the same render. */
    closed: number;
};

/** The whole navigation, fully open, fits the scroll area. Independent of which groups are open. */
export function navigationFits({
    available,
    current,
    closed,
}: NavMeasure): boolean {
    return current + closed <= available;
}

export type GroupOpenInput = {
    /** The user's saved choice for this group, if any. */
    stored: boolean | undefined;
    /** The whole navigation fits the viewport with every group open. */
    fits: boolean;
    /** The group was opened automatically because the current page is inside it. */
    autoOpened: boolean;
};

/** A saved choice beats the default; the default is open when everything fits; the active group always opens. */
export function resolveGroupOpen({
    stored,
    fits,
    autoOpened,
}: GroupOpenInput): boolean {
    return autoOpened || (stored ?? fits);
}

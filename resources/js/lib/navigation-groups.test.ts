import { Home } from 'lucide-react';
import { describe, expect, it, vi } from 'vitest';
import type { PermissionNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';
import {
    activeGroupId,
    activeNavItem,
    groupVisibleNav,
    isActiveNavItem,
    navigationGroups,
    parseOpenGroups,
} from '@/lib/navigation-groups';

vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/admin/data-reviews', () => ({ index: () => '/dr' }));
vi.mock('@/routes/admin/letter-settings', () => ({ edit: () => '/ls' }));
vi.mock('@/routes/admin/lookups', () => ({ index: () => '/lk' }));
vi.mock('@/routes/admin/users', () => ({ index: () => '/admin/users' }));
vi.mock('@/routes/audit', () => ({ index: () => '/audit' }));
vi.mock('@/routes/persons', () => ({ index: () => '/persons' }));
vi.mock('@/routes/roles', () => ({ index: () => '/roles' }));

const item = (title: string, permission: string | null = null) =>
    ({
        title,
        href: `/${title}`,
        icon: Home,
        permission,
    }) satisfies PermissionNavItem;

const fixture: PermissionNavItem[] = [
    item('الرئيسية'),
    item('الاستعلام', 'persons.view'),
    item('المستخدمون', 'users.manage'),
    item('سجل التدقيق', 'audit.view'),
    item('قسم جديد', 'new.view'),
];

const groupsFor = (permissions: string[]) =>
    groupVisibleNav(visibleNavItems(fixture, permissions));

describe('navigationGroups', () => {
    it('keeps the agreed group order', () => {
        expect(navigationGroups.map((group) => group.label)).toEqual([
            'الرئيسية',
            'الهيكل',
            'دراسات الحالة والصرف',
            'الحالات الإنسانية',
            'الشهداء',
            'طلبات الأعضاء',
            'التقارير',
            'الإدارة',
        ]);
    });

    it('maps every routed item, or lands it in the fallback group', () => {
        const everything = visibleNavItems(
            navigationItems,
            navigationItems.flatMap((entry) => entry.permission ?? []),
        );
        const grouped = groupVisibleNav(everything).flatMap((group) =>
            group.items.map((entry) => entry.title),
        );

        expect(grouped.sort()).toEqual(
            everything.map((entry) => entry.title).sort(),
        );
    });

    it('maps the known titles without using the fallback', () => {
        const everything = visibleNavItems(
            navigationItems,
            navigationItems.flatMap((entry) => entry.permission ?? []),
        );

        expect(
            groupVisibleNav(everything).some((group) => group.id === 'other'),
        ).toBe(false);
    });
});

describe('navigation titles added by later features', () => {
    const groupOf = (title: string) => groupVisibleNav([item(title)])[0].id;

    it('keeps case studies, approval and the pending list in one group', () => {
        expect(groupOf('دراسات الحالة')).toBe('case-studies');
        expect(groupOf('الاعتماد والصرف')).toBe('case-studies');
        expect(groupOf('قيد الانتظار')).toBe('case-studies');
        expect(groupOf('فحص الكشوفات')).toBe('case-studies');
    });

    it('puts the humanitarian cases and their batches in their own group', () => {
        expect(groupOf('حالات إنسانية')).toBe('humanitarian-cases');
        expect(groupOf('كشوف الحالات الإنسانية')).toBe('humanitarian-cases');
    });

    it('puts the data review next to the persons search', () => {
        expect(groupOf('مراجعة البيانات')).toBe('persons');
    });

    it('keeps the ticket and intake pages in the member-requests group', () => {
        expect(groupOf('تذاكر الطلبات')).toBe('member-requests');
        expect(groupOf('استقبال الطلبات')).toBe('member-requests');
    });

    it('keeps the incoming letters next to the member requests pages', () => {
        expect(groupOf('الكتب الواردة من المحافظات')).toBe('member-requests');
    });

    it('puts the case-study and disbursement reports under reports', () => {
        expect(groupOf('تقرير الدراسات')).toBe('reports');
        expect(groupOf('تقرير الصرف')).toBe('reports');
    });
});

describe('groupVisibleNav', () => {
    it('renders the home group without a label', () => {
        expect(groupsFor([])[0]).toMatchObject({ id: 'home', label: null });
    });

    it('drops groups without a visible item', () => {
        expect(groupsFor([]).map((group) => group.id)).toEqual(['home']);
    });

    it('filters by permission end to end and keeps the order', () => {
        const groups = groupsFor(['audit.view', 'persons.view']);

        expect(groups.map((group) => group.id)).toEqual([
            'home',
            'persons',
            'admin',
        ]);
        expect(groups[2].items.map((entry) => entry.title)).toEqual([
            'سجل التدقيق',
        ]);
    });

    it('orders items inside a group by the group definition', () => {
        const groups = groupsFor(['audit.view', 'users.manage']);

        expect(groups[1].items.map((entry) => entry.title)).toEqual([
            'المستخدمون',
            'سجل التدقيق',
        ]);
    });

    it('puts unmapped titles in a final group so nothing disappears', () => {
        const groups = groupsFor(['new.view', 'users.manage']);
        const last = groups[groups.length - 1];

        expect(last).toMatchObject({ id: 'other', label: 'أخرى' });
        expect(last.items.map((entry) => entry.title)).toEqual(['قسم جديد']);
    });
});

describe('isActiveNavItem', () => {
    it('matches the page itself', () => {
        expect(isActiveNavItem('/admin/users', '/admin/users')).toBe(true);
    });

    it('keeps the list active on nested detail pages', () => {
        expect(isActiveNavItem('/admin/users/5', '/admin/users')).toBe(true);
    });

    it('does not match a sibling that shares a prefix', () => {
        expect(isActiveNavItem('/admin/users-old', '/admin/users')).toBe(false);
        expect(isActiveNavItem('/roles', '/admin/users')).toBe(false);
    });

    it('accepts absolute urls', () => {
        expect(
            isActiveNavItem('/admin/users/5', 'http://app.test/admin/users'),
        ).toBe(true);
    });
});

describe('activeNavItem', () => {
    const items = [
        { title: 'الاعتماد والصرف', href: '/disbursements' },
        { title: 'قيد الانتظار', href: '/disbursements/pending' },
        { title: 'الاستعلام', href: '/persons' },
    ];

    it('lights only the longest matching item', () => {
        expect(activeNavItem('/disbursements/pending', items)?.title).toBe(
            'قيد الانتظار',
        );
    });

    it('keeps the parent active on its own detail pages', () => {
        expect(activeNavItem('/disbursements/12', items)?.title).toBe(
            'الاعتماد والصرف',
        );
    });

    it('returns null when nothing matches', () => {
        expect(activeNavItem('/settings', items)).toBeNull();
    });

    it('resolves items that share a path to the later, more specific one', () => {
        const shared = [
            { title: 'التقارير', href: '/reports/structure' },
            { title: 'تقرير الهيكل', href: '/reports/structure' },
        ];

        expect(activeNavItem('/reports/structure', shared)?.title).toBe(
            'تقرير الهيكل',
        );
    });
});

describe('activeGroupId', () => {
    const groups = groupVisibleNav([
        { ...item('الاستعلام'), href: '/persons' },
        { ...item('المستخدمون'), href: '/admin/users' },
        { ...item('قسم جديد'), href: '/new' },
    ]);

    it('finds the group that holds the current page', () => {
        expect(activeGroupId('/admin/users', groups)).toBe('admin');
        expect(activeGroupId('/persons/5', groups)).toBe('persons');
    });

    it('is null on a page outside the menu', () => {
        expect(activeGroupId('/profile', groups)).toBeNull();
    });
});

describe('collapsible groups', () => {
    it('folds the long groups, reports and admin, and nothing else', () => {
        expect(
            navigationGroups
                .filter((group) => group.collapsible)
                .map((group) => group.id),
        ).toEqual(['reports', 'admin']);
    });

    it('passes the flag on to the visible groups', () => {
        const groups = groupVisibleNav([item('الاستعلام'), item('المستخدمون')]);

        expect(groups.map((group) => group.collapsible)).toEqual([
            false,
            true,
        ]);
    });
});

describe('parseOpenGroups', () => {
    it('reads saved booleans', () => {
        expect(parseOpenGroups('{"admin":true,"reports":false}')).toEqual({
            admin: true,
            reports: false,
        });
    });

    it('drops values that are not booleans', () => {
        expect(parseOpenGroups('{"admin":"yes","reports":true}')).toEqual({
            reports: true,
        });
    });

    it('treats missing or broken storage as empty', () => {
        expect(parseOpenGroups(null)).toEqual({});
        expect(parseOpenGroups('')).toEqual({});
        expect(parseOpenGroups('{oops')).toEqual({});
        expect(parseOpenGroups('[1,2]')).toEqual({});
        expect(parseOpenGroups('null')).toEqual({});
    });
});

describe('humanitarian cases group', () => {
    const real = (permissions: string[]) =>
        groupVisibleNav(visibleNavItems(navigationItems, permissions));
    const titlesOf = (id: string, permissions: string[]) =>
        real(permissions)
            .find((group) => group.id === id)
            ?.items.map((entry) => entry.groupTitle ?? entry.title);

    it('lists the cases then the batches with short labels', () => {
        expect(titlesOf('humanitarian-cases', ['external_cases.view'])).toEqual(
            ['الحالات', 'الكشوف'],
        );
    });

    it('keeps the case-study group order without the humanitarian items', () => {
        expect(
            titlesOf('case-studies', [
                'case_studies.view',
                'disbursements.view',
                'external_cases.view',
            ]),
        ).toEqual(['دراسات الحالة', 'الاعتماد والصرف', 'قيد الانتظار']);
    });

    it('lists the sheet check after the approval, for both permissions only', () => {
        const all = ['case_studies.view', 'persons.view', 'disbursements.view'];

        expect(titlesOf('case-studies', all)).toEqual([
            'دراسات الحالة',
            'الاعتماد والصرف',
            'فحص الكشوفات',
            'فحص الكشوفات على الهيكل',
            'قيد الانتظار',
        ]);
        expect(titlesOf('case-studies', ['case_studies.view'])).not.toContain(
            'فحص الكشوفات',
        );
    });

    it('lists the structure check for persons.view alone', () => {
        expect(titlesOf('case-studies', ['persons.view'])).toEqual([
            'فحص الكشوفات على الهيكل',
        ]);
    });

    it('lists the saved lists after the sheet check, for both permissions only', () => {
        expect(
            titlesOf('case-studies', [
                'case_studies.view',
                'persons.view',
                'saved_lists.view',
            ]),
        ).toEqual([
            'دراسات الحالة',
            'فحص الكشوفات',
            'فحص الكشوفات على الهيكل',
            'الكشوفات المحفوظة',
        ]);
        expect(titlesOf('case-studies', ['saved_lists.view'])).toBeUndefined();
    });

    it('hides the group from a user without external_cases.view', () => {
        const ids = real(['case_studies.view']).map((group) => group.id);

        expect(ids).not.toContain('humanitarian-cases');
        expect(ids).toContain('case-studies');
    });

    it('keeps the full titles available for palettes and the mobile bar', () => {
        const items = visibleNavItems(navigationItems, ['external_cases.view']);

        // The dashboard needs no permission, so it is always listed first.
        expect(items.map((entry) => entry.title)).toEqual([
            'الرئيسية',
            'حالات إنسانية',
            'كشوف الحالات الإنسانية',
        ]);
    });
});

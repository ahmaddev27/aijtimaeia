import { Home } from 'lucide-react';
import { describe, expect, it, vi } from 'vitest';
import type { PermissionNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';
import {
    groupVisibleNav,
    isActiveNavItem,
    navigationGroups,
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
    });

    it('puts the data review next to the persons search', () => {
        expect(groupOf('مراجعة البيانات')).toBe('persons');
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

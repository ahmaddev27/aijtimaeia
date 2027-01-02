import { Home } from 'lucide-react';
import { describe, expect, it, vi } from 'vitest';
import type { PermissionNavItem } from '@/lib/navigation';
import { navigationItems, visibleNavItems } from '@/lib/navigation';

vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/admin/users', () => ({ index: () => '/admin/users' }));
vi.mock('@/routes/persons', () => ({ index: () => '/persons' }));

const fixture: PermissionNavItem[] = [
    { title: 'عام', href: '/open', icon: Home, permission: null },
    {
        title: 'مقيّد',
        href: '/restricted',
        icon: Home,
        permission: 'fixture.view',
    },
    {
        title: 'مزدوج',
        href: '/both',
        icon: Home,
        permission: ['fixture.view', 'fixture.manage'],
    },
    { title: 'بلا مسار', href: null, icon: Home, permission: null },
];

const titlesFor = (permissions: string[]) =>
    visibleNavItems(fixture, permissions).map((item) => item.title);

describe('visibleNavItems', () => {
    it('shows only unrestricted items without permissions', () => {
        expect(titlesFor([])).toEqual(['عام']);
    });

    it('shows restricted items when the permission is granted', () => {
        expect(titlesFor(['fixture.view'])).toEqual(['عام', 'مقيّد']);
    });

    it('requires every permission of a list', () => {
        expect(titlesFor(['fixture.manage'])).not.toContain('مزدوج');
        expect(titlesFor(['fixture.view'])).not.toContain('مزدوج');
        expect(titlesFor(['fixture.view', 'fixture.manage'])).toContain('مزدوج');
    });

    it('never renders items whose route does not exist yet', () => {
        expect(titlesFor(['fixture.view'])).not.toContain('بلا مسار');
    });
});

describe('data quality report item', () => {
    const quality = (permissions: string[]) =>
        visibleNavItems(navigationItems, permissions).some(
            (item) => item.title === 'تقرير جودة البيانات',
        );

    it('needs both reports.view and data_review.manage', () => {
        expect(quality(['data_review.manage'])).toBe(false);
        expect(quality(['reports.view'])).toBe(false);
        expect(quality(['reports.view', 'data_review.manage'])).toBe(true);
    });
});

describe('martyr records item', () => {
    const titles = (permissions: string[]) =>
        visibleNavItems(navigationItems, permissions).map((item) => item.title);

    it('needs martyrs.view', () => {
        expect(titles(['martyrs.manage'])).not.toContain('بيانات الشهداء');
        expect(titles(['martyrs.view'])).toContain('بيانات الشهداء');
    });

    it('keeps the first four tabs of a role as they were', () => {
        const before = titles([
            'persons.view',
            'case_studies.view',
            'correspondences.view',
        ]);
        const after = titles([
            'persons.view',
            'case_studies.view',
            'correspondences.view',
            'martyrs.view',
        ]);

        expect(after.slice(0, 4)).toEqual(before.slice(0, 4));
    });
});

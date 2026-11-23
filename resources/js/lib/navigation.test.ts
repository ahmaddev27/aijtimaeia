import { Home } from 'lucide-react';
import { describe, expect, it, vi } from 'vitest';
import type { PermissionNavItem } from '@/lib/navigation';
import { visibleNavItems } from '@/lib/navigation';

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

    it('never renders items whose route does not exist yet', () => {
        expect(titlesFor(['fixture.view'])).not.toContain('بلا مسار');
    });
});

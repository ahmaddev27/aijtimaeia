// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { ManagedUser } from './types';
import UsersIndex from './index';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('./user-create-dialog', () => ({ UserCreateDialog: () => null }));
vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/admin/users', () => {
    const route = (url: string) =>
        Object.assign(() => url, { url: () => url });

    return {
        index: route('/admin/users'),
        create: route('/admin/users/create'),
        show: route('/admin/users/1'),
    };
});

afterEach(cleanup);

const user: ManagedUser = {
    id: 1,
    name: 'مستخدم تجريبي',
    username: 'seen.fake',
    is_active: true,
    two_factor_exempt: false,
    two_factor_enabled: false,
    must_change_password: false,
    last_login_at: '2026-11-25T18:06:00Z',
    roles: [],
};

const renderPage = (users: ManagedUser[]) =>
    render(
        <UsersIndex
            users={{ data: users, meta: { links: [] } }}
            filters={{}}
            roles={[]}
            open_create={false}
        />,
    );

describe('UsersIndex last login', () => {
    it('shows the last login column with the date and time', () => {
        renderPage([user]);

        expect(screen.getAllByText('آخر دخول').length).toBeGreaterThan(0);
        expect(screen.getAllByText('25-11-2026 6:06 م').length).toBeGreaterThan(
            0,
        );
    });

    it('says «لم يسجل دخول» for a user who never signed in', () => {
        renderPage([{ ...user, last_login_at: null }]);

        expect(screen.getAllByText('لم يسجل دخول').length).toBeGreaterThan(0);
    });
});

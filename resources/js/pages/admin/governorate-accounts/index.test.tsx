// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import type { GovernorateRow } from './types';
import GovernorateAccountsIndex from './index';

vi.mock('@inertiajs/react', async () => {
    const base = (await import('@/test/inertia')).inertiaMock();

    return {
        ...base,
        useForm: <T extends object>(initial: T) => ({
            data: initial,
            setData: vi.fn(),
            errors: {},
            processing: false,
            reset: vi.fn(),
            clearErrors: vi.fn(),
            post: vi.fn(),
        }),
    };
});
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <>{children}</>,
}));
vi.mock('@/routes', () => ({ dashboard: () => '/dashboard' }));
vi.mock('@/routes/admin/governorate-accounts', () => {
    const route = (url: string) => Object.assign(() => url, { url: () => url });

    return {
        index: route('/admin/governorate-accounts'),
        store: route('/admin/governorate-accounts'),
        resetPassword: route('/reset-password'),
        resetTwoFactor: route('/reset-two-factor'),
        activate: route('/activate'),
        deactivate: route('/deactivate'),
    };
});

afterEach(cleanup);

const account = {
    id: 7,
    name: 'حساب تجريبي',
    username: 'gov.fake',
    must_change_password: false,
    two_factor_enabled: false,
    last_login_at: null,
};

const rows: GovernorateRow[] = [
    { governorate_id: 1, governorate: 'محافظة أ', status: 'active', account },
    { governorate_id: 2, governorate: 'محافظة ب', status: 'none', account: null },
    {
        governorate_id: 3,
        governorate: 'محافظة ج',
        status: 'inactive',
        account: {
            ...account,
            id: 8,
            username: 'gov.off',
            last_login_at: '2026-11-25T09:05:00Z',
        },
    },
];

const renderPage = (canCreate = true) =>
    render(
        <GovernorateAccountsIndex
            rows={rows}
            can_create={canCreate}
            status={null}
            generatedPassword={null}
            generatedUsername={null}
        />,
    );

describe('GovernorateAccountsIndex', () => {
    it('shows every governorate with its status', () => {
        renderPage();

        expect(screen.getAllByText('فعّال').length).toBeGreaterThan(0);
        expect(screen.getAllByText('معطّل').length).toBeGreaterThan(0);
        expect(screen.getAllByText('بدون حساب').length).toBeGreaterThan(0);
        expect(screen.getAllByText('محافظة ب').length).toBeGreaterThan(0);
    });

    it('shows the last login, and says when the account never signed in', () => {
        renderPage();

        expect(screen.getAllByText('آخر دخول').length).toBeGreaterThan(0);
        expect(screen.getAllByText('25-11-2026 9:05 ص').length).toBeGreaterThan(0);
        expect(screen.getAllByText('لم يسجل دخول').length).toBeGreaterThan(0);
    });

    it('opens the create dialog for a governorate without an account', () => {
        renderPage();

        fireEvent.click(screen.getAllByRole('button', { name: 'إنشاء حساب' })[0]);

        expect(
            screen.getByText('إنشاء حساب لمحافظة محافظة ب'),
        ).toBeTruthy();
    });

    it('hides the create button when the user may not create accounts', () => {
        renderPage(false);

        expect(screen.queryByRole('button', { name: 'إنشاء حساب' })).toBeNull();
    });

    it('shows the one-time password once with a warning', () => {
        render(
            <GovernorateAccountsIndex
                rows={rows}
                can_create
                status={null}
                generatedPassword="Temp-Pass-123"
                generatedUsername="gov.new"
            />,
        );

        expect(screen.getByText('Temp-Pass-123')).toBeTruthy();
        expect(screen.getByText('تظهر مرة واحدة فقط.')).toBeTruthy();
    });
});

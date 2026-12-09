// @vitest-environment jsdom
import { cleanup, renderHook } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { resetInertia, setPageProps } from '@/test/inertia';
import { useVisibleNav, useVisibleNavGroups } from './use-visible-nav';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);

afterEach(() => {
    cleanup();
    resetInertia();
});

const signIn = (accountType: string, permissions: string[]) =>
    setPageProps({
        auth: { user: { id: 1, account_type: accountType }, permissions },
    });

describe('portal navigation', () => {
    it('gives a governorate account only the portal entries', () => {
        signIn('governorate', ['member_requests.view', 'users.manage']);

        const { result } = renderHook(() => useVisibleNav());

        expect(result.current.map((item) => item.title)).toEqual([
            'الرئيسية',
            'طلبات المساعدة',
            'إعدادات الحساب',
        ]);
    });

    it('shows the sent letters entry only with the send-letter permission', () => {
        signIn('governorate', ['member_requests.send_letter']);

        const { result } = renderHook(() => useVisibleNav());

        expect(result.current.map((item) => item.title)).toEqual([
            'الرئيسية',
            'طلبات المساعدة',
            'الكتب المرسلة',
            'إعدادات الحساب',
        ]);
    });

    it('shows the incoming letters entry only with the letters permission', () => {
        signIn('staff', ['governorate_letters.view']);

        const { result } = renderHook(() => useVisibleNav());
        const titles = result.current.map((item) => item.title);

        expect(titles).toContain('الكتب الواردة من المحافظات');
        expect(titles).not.toContain('الكتب المرسلة');
    });

    it('puts the portal entries in one group without a heading', () => {
        signIn('governorate', []);

        const { result } = renderHook(() => useVisibleNavGroups());

        expect(result.current).toHaveLength(1);
        expect(result.current[0].label).toBeNull();
    });

    it('lists the governorate accounts screen for a staff user who manages users', () => {
        signIn('staff', ['users.manage', 'admin.view']);

        const { result } = renderHook(() => useVisibleNav());
        const titles = result.current.map((item) => item.title);

        expect(titles).toContain('حسابات المحافظات');
        expect(titles).not.toContain('طلبات المساعدة');
    });

    it('hides the governorate accounts screen without users.manage', () => {
        signIn('staff', []);

        const { result } = renderHook(() => useVisibleNav());

        expect(result.current.map((item) => item.title)).not.toContain(
            'حسابات المحافظات',
        );
    });
});

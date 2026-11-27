// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { resetInertia, setPageProps } from '@/test/inertia';
import '@/test/dom';
import Profile from './profile';

vi.mock('@inertiajs/react', async () => ({
    ...(await (await import('@/test/inertia')).inertiaMock()),
    Form: ({
        children,
    }: {
        children: (state: Record<string, unknown>) => ReactNode;
    }) => (
        <form>
            {children({
                errors: {},
                processing: false,
                recentlySuccessful: false,
            })}
        </form>
    ),
}));
vi.mock('@/actions/App/Http/Controllers/Settings/ProfileController', () => ({
    default: { updatePassword: { form: () => ({}) } },
}));
vi.mock('@/routes/profile', () => ({ edit: () => ({ url: '/settings' }) }));
vi.mock('@/layouts/app-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));
vi.mock('@/layouts/settings/layout', () => ({
    default: ({
        children,
        notice,
    }: {
        children: ReactNode;
        notice?: ReactNode;
    }) => (
        <div>
            {notice}
            {children}
        </div>
    ),
}));

beforeEach(() => {
    resetInertia();
    setPageProps({ auth: { user: { name: 'مستخدم', username: 'user.one' } } });
});
afterEach(cleanup);

describe('Profile password notice', () => {
    it('shows the warning and focuses the current password when a change is required', () => {
        render(<Profile mustChangePassword />);

        expect(screen.getByText('مطلوب تغيير كلمة المرور')).toBeTruthy();
        expect(document.activeElement).toBe(
            document.getElementById('current_password'),
        );
    });

    it('shows no warning when no change is required', () => {
        render(<Profile mustChangePassword={false} />);

        fireEvent.change(document.getElementById('current_password')!, {
            target: { value: 'typed-value1' },
        });

        expect(screen.queryByText('مطلوب تغيير كلمة المرور')).toBeNull();
        expect(document.activeElement).not.toBe(
            document.getElementById('current_password'),
        );
    });
});

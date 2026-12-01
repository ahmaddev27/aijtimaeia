// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import TwoFactorChallenge from './two-factor-challenge';

vi.mock('@inertiajs/react', async () => ({
    ...(await (await import('@/test/inertia')).inertiaMock()),
    Form: ({
        children,
    }: {
        children: (state: Record<string, unknown>) => ReactNode;
    }) => (
        <form>
            {children({ errors: {}, processing: false, clearErrors: () => {} })}
        </form>
    ),
}));
vi.mock('@/routes/two-factor/login', () => ({
    default: {},
    store: { form: () => ({}) },
}));
vi.mock('@/layouts/auth-layout', () => ({
    default: ({ children }: { children: ReactNode }) => <div>{children}</div>,
}));

afterEach(cleanup);

describe('TwoFactorChallenge', () => {
    it('gives the code input an Arabic accessible name', () => {
        render(<TwoFactorChallenge />);

        expect(
            screen.getByRole('textbox', { name: 'رمز التحقق' }),
        ).toBeTruthy();
    });

    it('swaps it for the recovery input when the user switches', () => {
        render(<TwoFactorChallenge />);

        fireEvent.click(
            screen.getByRole('button', { name: /الدخول برمز الاسترداد/ }),
        );

        expect(
            screen.queryByRole('textbox', { name: 'رمز التحقق' }),
        ).toBeNull();
        expect(screen.getByPlaceholderText('أدخل رمز الاسترداد')).toBeTruthy();
    });
});

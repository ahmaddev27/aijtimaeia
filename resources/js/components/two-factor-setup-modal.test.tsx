// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ReactNode } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import TwoFactorSetupModal from '@/components/two-factor-setup-modal';
import { TooltipProvider } from '@/components/ui/tooltip';
import '@/test/dom';

vi.mock('@inertiajs/react', async () => ({
    ...(await (await import('@/test/inertia')).inertiaMock()),
    Form: ({
        children,
    }: {
        children: (state: Record<string, unknown>) => ReactNode;
    }) => <form>{children({ errors: {}, processing: false })}</form>,
}));
vi.mock('@/routes/two-factor', () => ({
    confirm: { form: () => ({}) },
}));

afterEach(cleanup);

describe('TwoFactorSetupModal', () => {
    it('names the verification code input in Arabic', () => {
        render(
            <TooltipProvider>
                <TwoFactorSetupModal
                    isOpen
                    onClose={() => {}}
                    requiresConfirmation
                    twoFactorEnabled={false}
                    qrCodeSrc="<svg></svg>"
                    manualSetupKey="TESTKEY"
                    clearSetupData={() => {}}
                    fetchSetupData={async () => {}}
                    errors={[]}
                />
            </TooltipProvider>,
        );

        fireEvent.click(screen.getByRole('button', { name: 'متابعة' }));

        expect(
            screen.getByRole('textbox', { name: 'رمز التحقق' }),
        ).toBeTruthy();
    });
});

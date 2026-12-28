// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { TooltipProvider } from '@/components/ui/tooltip';
import { resetInertia, setPageProps } from '@/test/inertia';
import { CaseCorrespondenceButton } from './correspondence-button';
import type { CaseCorrespondence } from './correspondence-button';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/correspondences', () => ({
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
    word: (id: number) => ({ url: `/correspondences/${id}/word` }),
    edit: (id: number) => ({ url: `/correspondences/${id}/edit` }),
}));
vi.mock('@/routes/external-disbursements', () => ({
    show: { url: (id: number) => `/external-disbursements/${id}` },
}));
vi.mock('@/routes/admin/letter-settings', () => ({
    edit: () => ({ url: '/admin/letter-settings' }),
}));
vi.mock('../case-studies/correspondence-confirm-dialog', () => ({
    CorrespondenceConfirmDialog: ({
        open,
        externalCaseId,
    }: {
        open: boolean;
        externalCaseId: number;
    }) =>
        open ? <div data-testid="confirm-dialog">{externalCaseId}</div> : null,
}));

beforeEach(() => {
    resetInertia();
    setPageProps({ auth: { permissions: [] } });
});
afterEach(cleanup);

const correspondence = (
    patch: Partial<CaseCorrespondence> = {},
): CaseCorrespondence => ({
    mode: 'create',
    disabled_reason: null,
    recipient_set: true,
    letter: null,
    letter_viewable: true,
    ...patch,
});

const draw = (value: CaseCorrespondence) =>
    render(
        <TooltipProvider>
            <CaseCorrespondenceButton caseId={7} correspondence={value} />
        </TooltipProvider>,
    );

describe('CaseCorrespondenceButton', () => {
    it('asks for the confirmation of a disbursed case without a letter', () => {
        draw(correspondence());

        fireEvent.click(screen.getByRole('button', { name: 'إرسال مراسلة' }));

        expect(screen.getByTestId('confirm-dialog').textContent).toBe('7');
    });

    it('prints the letter a case already has, with its number once', () => {
        draw(correspondence({ letter: { id: 8, number: '8/2026' } }));

        expect(screen.getByText('طباعة المراسلة')).toBeTruthy();
        expect(screen.getAllByText('8/2026')).toHaveLength(1);
        expect(screen.queryByText('إرسال مراسلة')).toBeNull();
    });

    it('sends a case in a batch to its approval screen', () => {
        draw(correspondence({ mode: 'disburse' }));

        expect(
            screen
                .getByRole('link', { name: 'إرسال مراسلة' })
                .getAttribute('href'),
        ).toBe('/external-disbursements/7');
    });

    it('is off, with its reason, when the server gives one', () => {
        draw(
            correspondence({
                mode: null,
                disabled_reason: 'المراسلة بعد الصرف',
            }),
        );
        const button = screen.getByRole('button', {
            name: 'إرسال مراسلة',
        }) as HTMLButtonElement;

        expect(button.disabled).toBe(true);
        expect(screen.getByText('المراسلة بعد الصرف')).toBeTruthy();
    });

    it('is off while the recipient is not set', () => {
        draw(correspondence({ recipient_set: false }));
        const button = screen.getByRole('button', {
            name: 'إرسال مراسلة',
        }) as HTMLButtonElement;

        expect(button.disabled).toBe(true);
        expect(screen.getByText(/المرسل إليه/)).toBeTruthy();
    });
});

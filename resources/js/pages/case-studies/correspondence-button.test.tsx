// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { TooltipProvider } from '@/components/ui/tooltip';
import { CorrespondenceButton } from './correspondence-button';
import type { StudyCorrespondence } from './correspondence-button';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/correspondences', () => ({
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
    word: (id: number) => ({ url: `/correspondences/${id}/word` }),
    edit: (id: number) => ({ url: `/correspondences/${id}/edit` }),
}));
vi.mock('../disbursements/approve-dialog', () => ({
    ApproveDialog: ({ open }: { open: boolean }) =>
        open ? <div data-testid="approve-dialog" /> : null,
}));
vi.mock('./correspondence-confirm-dialog', () => ({
    CorrespondenceConfirmDialog: ({ open }: { open: boolean }) =>
        open ? <div data-testid="reason-dialog" /> : null,
}));

afterEach(cleanup);

const study = { id: 5, number: '5/2026', amount: '100', currency: 'USD' };

const correspondence = (
    patch: Partial<StudyCorrespondence> = {},
): StudyCorrespondence => ({
    mode: 'disburse',
    disabled_reason: null,
    recipient_set: true,
    letter: null,
    letter_viewable: true,
    open: false,
    disbursement: { currencies: [], governorate: null, budget: null },
    ...patch,
});

const draw = (value: StudyCorrespondence) =>
    render(
        <TooltipProvider>
            <CorrespondenceButton study={study} correspondence={value} />
        </TooltipProvider>,
    );

const editLink = () => screen.getByRole('link', { name: 'تعديل المراسلة' });

describe('CorrespondenceButton opened from the list', () => {
    it('starts with the disbursement dialog open when asked to', () => {
        draw(correspondence({ open: true }));

        expect(screen.getByTestId('approve-dialog')).toBeTruthy();
        expect(screen.queryByTestId('reason-dialog')).toBeNull();
    });

    it('stays closed without the flag', () => {
        draw(correspondence());

        expect(screen.queryByTestId('approve-dialog')).toBeNull();
    });

    it('opens nothing when the server holds no disbursement data', () => {
        draw(correspondence({ open: true, disbursement: null }));

        expect(screen.queryByTestId('approve-dialog')).toBeNull();
    });
});

describe('CorrespondenceButton with a letter', () => {
    it('prints the letter instead of making another, with its number once', () => {
        draw(
            correspondence({
                mode: 'create',
                letter: { id: 8, number: '8/2026' },
            }),
        );

        expect(
            screen.getByRole('button', { name: 'طباعة المراسلة' }),
        ).toBeTruthy();
        expect(
            screen.queryByRole('button', { name: 'إرسال مراسلة' }),
        ).toBeNull();
        expect(screen.getAllByText('8/2026')).toHaveLength(1);
    });

    it('is off, with a reason, for someone who may not view letters', () => {
        draw(
            correspondence({
                mode: 'create',
                letter: { id: 8, number: '8/2026' },
                letter_viewable: false,
            }),
        );

        const button = screen.getByRole('button', { name: 'طباعة المراسلة' });

        expect(button.hasAttribute('disabled')).toBe(true);
        expect(button.getAttribute('title')).toContain('صلاحية');
        expect(editLink().getAttribute('href')).toBe('/correspondences/8/edit');
    });

    it('links to the page that edits the letter', () => {
        draw(
            correspondence({
                mode: 'create',
                letter: { id: 8, number: '8/2026' },
            }),
        );

        expect(editLink().getAttribute('href')).toBe('/correspondences/8/edit');
    });
});

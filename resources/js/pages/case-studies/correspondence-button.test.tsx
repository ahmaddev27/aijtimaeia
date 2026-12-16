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
}));
vi.mock('../disbursements/approve-dialog', () => ({
    ApproveDialog: ({ open }: { open: boolean }) =>
        open ? <div data-testid="approve-dialog" /> : null,
}));
vi.mock('./correspondence-reason-dialog', () => ({
    CorrespondenceReasonDialog: ({ open }: { open: boolean }) =>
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
    letters: [],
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

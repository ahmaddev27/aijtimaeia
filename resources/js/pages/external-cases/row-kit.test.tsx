// @vitest-environment jsdom
import { cleanup, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { RowActions, sendState } from '@/components/row-actions';
import type { RowActionRules } from '@/components/row-actions';
import { TooltipProvider } from '@/components/ui/tooltip';
import { caseRowKit } from './row-kit';
import type { CaseActionRow } from './row-kit';

vi.mock('@inertiajs/react', async () =>
    (await import('@/test/inertia')).inertiaMock(),
);
vi.mock('@/routes/correspondences', () => ({
    pdf: (id: number) => ({ url: `/correspondences/${id}/pdf` }),
    word: (id: number) => ({ url: `/correspondences/${id}/word` }),
}));
vi.mock('@/routes/external-cases', () => ({
    edit: (id: number) => ({ url: `/external-cases/${id}/edit` }),
    letter: (id: number) => ({ url: `/external-cases/${id}/letter` }),
}));
vi.mock('@/routes/external-disbursements', () => ({
    show: (id: number) => ({ url: `/external-disbursements/${id}` }),
}));
vi.mock('@/routes/admin/letter-settings', () => ({
    edit: () => ({ url: '/admin/letter-settings' }),
}));

afterEach(cleanup);

const rules: RowActionRules = {
    canPrint: true,
    canCorrespond: true,
    canUpdate: true,
    canDelete: true,
    canDeleteDisbursed: true,
    canDisburse: true,
    canViewLetters: true,
    recipientSet: true,
    notes: {
        needs_approval: 'يحتاج اعتماد',
        letter_not_viewable: 'لا صلاحية عرض المراسلات',
        not_eligible: 'المراسلة بعد الصرف',
        not_pending_update: 'لا تعديل بعد الكشف',
        delete_needs_revert: 'لا حذف بعد الصرف',
    },
};

const row = (patch: Partial<CaseActionRow> = {}): CaseActionRow => ({
    id: 5,
    number: '5/2026',
    status: { value: 'disbursed', label: 'تم الصرف' },
    send_mode: 'create',
    editable: false,
    ...patch,
});

const draw = (value: CaseActionRow, own: RowActionRules = rules) =>
    render(
        <TooltipProvider>
            <RowActions
                row={value}
                rules={own}
                kit={caseRowKit}
                onAsk={vi.fn()}
                onDelete={vi.fn()}
            />
        </TooltipProvider>,
    );

describe('the humanitarian row icons', () => {
    it('asks here for a disbursed case, prints the letter it has, visits the approval of a case in a batch', () => {
        expect(sendState(row(), rules, caseRowKit)).toEqual({ kind: 'ask' });
        expect(
            sendState(
                row({ correspondence: { id: 8, number: '8/2026' } }),
                rules,
                caseRowKit,
            ),
        ).toEqual({ kind: 'print', letter: { id: 8, number: '8/2026' } });
        expect(
            sendState(row({ send_mode: 'disburse' }), rules, caseRowKit),
        ).toEqual({ kind: 'visit' });
    });

    it('is off, with the reason, for a case with no letter at its status or for a viewer who may not approve', () => {
        expect(
            sendState(row({ send_mode: null }), rules, caseRowKit),
        ).toEqual({ kind: 'off', reason: 'المراسلة بعد الصرف' });
        expect(
            sendState(
                row({ send_mode: 'disburse' }),
                { ...rules, canDisburse: false },
                caseRowKit,
            ),
        ).toEqual({ kind: 'off', reason: 'يحتاج اعتماد' });
    });

    it('is off with the server reason for a disbursed case that cannot get a letter', () => {
        expect(
            sendState(
                row({ send_blocked: 'جنس صاحب الحالة غير مسجّل' }),
                rules,
                caseRowKit,
            ),
        ).toEqual({ kind: 'off', reason: 'جنس صاحب الحالة غير مسجّل' });
    });

    it('keeps the order print, correspondence, edit, delete with the case words', () => {
        const { container } = draw(row());

        const names = Array.from(
            container.querySelectorAll('[data-slot="row-actions"] [aria-label]'),
        ).map((element) => element.getAttribute('aria-label'));

        expect(names).toEqual([
            'طباعة كتاب الحالة 5/2026',
            'إرسال مراسلة للحالة 5/2026',
            'تعديل الحالة 5/2026',
            'حذف الحالة 5/2026',
        ]);
    });

    it('turns edit off for a case that is not editable but keeps delete on for every status', () => {
        draw(row());

        const edit = screen.getByRole('button', {
            name: 'تعديل الحالة 5/2026',
        }) as HTMLButtonElement;

        expect(edit.disabled).toBe(true);
        expect(edit.parentElement?.getAttribute('title')).toBe(
            'لا تعديل بعد الكشف',
        );
        expect(
            (
                screen.getByRole('button', {
                    name: 'حذف الحالة 5/2026',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(false);
        cleanup();

        draw(
            row({
                status: { value: 'governorate_approved', label: 'جديدة' },
                editable: true,
            }),
        );

        expect(
            screen
                .getByRole('link', { name: 'تعديل الحالة 5/2026' })
                .getAttribute('href'),
        ).toBe('/external-cases/5/edit');
    });

    it('turns delete off with the reason for a disbursed case when the user may not revert a disbursement, and for it only', () => {
        const noRevert = { ...rules, canDeleteDisbursed: false };

        draw(row(), noRevert);
        const off = screen.getByRole('button', {
            name: 'حذف الحالة 5/2026',
        }) as HTMLButtonElement;

        expect(off.disabled).toBe(true);
        expect(off.parentElement?.getAttribute('title')).toBe(
            'لا حذف بعد الصرف',
        );
        cleanup();

        draw(
            row({ status: { value: 'in_batch', label: 'بالكشف' } }),
            noRevert,
        );

        expect(
            (
                screen.getByRole('button', {
                    name: 'حذف الحالة 5/2026',
                }) as HTMLButtonElement
            ).disabled,
        ).toBe(false);
    });
});
